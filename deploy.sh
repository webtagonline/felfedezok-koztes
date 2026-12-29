#!/usr/bin/env bash
#
# Felfedezők köztes rendszer – frissítés a szerveren.
#
# Használat (a projekt mappájában, a cPanel Terminálban vagy SSH-n):
#   bash deploy.sh
#
# Lépések: karbantartási mód → adatbázismentés → git pull → composer install →
# migráció → gyorsítótárak → feladatsor újraindítása → híd-bővítmény frissítése.
#
# Csak a saját mappáját és a .env-ben megadott adatbázist érinti (előtte menti az adatbázist).
# A WordPress bővítménymappájába csak akkor másol, ha a .env-ben a DEPLOY_WP_PLUGIN_DIR meg van adva.
# Más PHP használata:  PHP_BIN=/opt/cpanel/ea-php84/root/usr/bin/php bash deploy.sh
#
# Rootként indítva magától átvált a mappa tulajdonosára (pl. a cPanel-fiók felhasználójára), és onnan fut:
# rootként a letöltött és generált fájlok a root tulajdonába kerülnének, és az oldal nem tudná írni őket.

set -euo pipefail

cd "$(dirname "$0")"

PHP="${PHP_BIN:-php}"

if [ "$(id -u)" -eq 0 ]; then
    OWNER="$(stat -c '%U' .)"
    if [ "$OWNER" != "root" ] && [ "$OWNER" != "UNKNOWN" ]; then
        echo "== Rootként indítva: átváltás a mappa tulajdonosára ($OWNER)"
        exec su - "$OWNER" -s /bin/bash -c "cd $(printf '%q' "$PWD") && PHP_BIN=$(printf '%q' "$PHP") COMPOSER_BIN=$(printf '%q' "${COMPOSER_BIN:-}") DEPLOY_BRANCH=$(printf '%q' "${DEPLOY_BRANCH:-main}") DEPLOY_BACKUP_DIR=$(printf '%q' "${DEPLOY_BACKUP_DIR:-../koztes-mentesek}") bash deploy.sh"
    fi
fi

# Composer: a megadott, a cPanelé, vagy a telepítő által letöltött composer.phar.
if [ -n "${COMPOSER_BIN:-}" ]; then
    COMPOSER=("$PHP" "$COMPOSER_BIN")
elif [ -x /opt/cpanel/composer/bin/composer ]; then
    COMPOSER=("$PHP" /opt/cpanel/composer/bin/composer)
else
    COMPOSER=("$PHP" composer.phar)
fi
BRANCH="${DEPLOY_BRANCH:-main}"

# A .env egy sorának értéke; ha a kulcs nincs a fájlban, üres (nem hiba).
env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d '=' -f 2- | sed -e 's/^"//' -e 's/"$//' || true
}

if [ ! -f .env ]; then
    echo "Hiányzik a .env fájl. Másold le a .env.example-t, és töltsd ki." >&2
    exit 1
fi

echo "== Karbantartási mód"
"$PHP" artisan down --retry=30 || true
trap '"$PHP" artisan up >/dev/null 2>&1 || true' EXIT

echo "== Adatbázismentés"
BACKUP_DIR="${DEPLOY_BACKUP_DIR:-../koztes-mentesek}"
KEEP="$(env_value DEPLOY_KEEP_BACKUPS)"; KEEP="${KEEP:-14}"
mkdir -p "$BACKUP_DIR"
# A mentésben személyes adat van: csak a fiók tulajdonosa olvashassa.
chmod 700 "$BACKUP_DIR" 2>/dev/null || true
DB_NAME="$(env_value DB_DATABASE)"
if [ -n "$DB_NAME" ] && command -v mysqldump >/dev/null 2>&1; then
    CNF="$(mktemp)"
    chmod 600 "$CNF"
    printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' \
        "$(env_value DB_USERNAME)" "$(env_value DB_PASSWORD)" "$(env_value DB_HOST)" "$(env_value DB_PORT)" > "$CNF"
    STAMP="$(date +%Y%m%d-%H%M%S)"
    (umask 077; mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$DB_NAME" | gzip > "$BACKUP_DIR/$DB_NAME-$STAMP.sql.gz")
    chmod 600 "$BACKUP_DIR"/"$DB_NAME"-*.sql.gz 2>/dev/null || true
    rm -f "$CNF"
    echo "   mentve: $BACKUP_DIR/$DB_NAME-$STAMP.sql.gz"
    ls -1t "$BACKUP_DIR"/"$DB_NAME"-*.sql.gz 2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f
else
    echo "   kihagyva (nincs DB_DATABASE vagy mysqldump)"
fi

echo "== Kód letöltése ($BRANCH)"
git fetch --prune origin
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"

echo "== Csomagok"
# Új csomag a composer.json-ban (pl. laravel/mcp): a helyi composer.lock-ba csak azok kerülnek be,
# a többi csomag verziója nem változik.
if [ -f composer.lock ]; then
    MISSING="$("$PHP" -r '$j = json_decode(file_get_contents("composer.json"), true); $l = json_decode(file_get_contents("composer.lock"), true); $have = array_column($l["packages"] ?? [], "name"); foreach (array_keys($j["require"] ?? []) as $p) { if (strpos($p, "/") !== false && ! in_array($p, $have, true)) { echo $p, " "; } }')"
    if [ -n "$MISSING" ]; then
        echo "   új csomag: $MISSING"
        # shellcheck disable=SC2086
        "${COMPOSER[@]}" update $MISSING --with-dependencies --no-dev --no-interaction --no-progress
    fi
fi
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "== Adatbázis-változások"
"$PHP" artisan migrate --force

# A ChatGPT-kapcsolat (OAuth) aláírókulcsai: csak egyszer készülnek, a storage mappában maradnak.
[ -f storage/oauth-private.key ] || "$PHP" artisan passport:keys

echo "== Gyorsítótárak"
"$PHP" artisan optimize:clear
"$PHP" artisan filament:assets
"$PHP" artisan optimize
"$PHP" artisan filament:optimize

echo "== Feladatsor újraindítása"
"$PHP" artisan queue:restart

PLUGIN_DIR="$(env_value DEPLOY_WP_PLUGIN_DIR)"
if [ -n "$PLUGIN_DIR" ] && [ -d bridge/felfedezok-hid ]; then
    echo "== Híd-bővítmény frissítése: $PLUGIN_DIR/felfedezok-hid"
    mkdir -p "$PLUGIN_DIR/felfedezok-hid"
    cp -R bridge/felfedezok-hid/. "$PLUGIN_DIR/felfedezok-hid/"
fi

echo "== Kész: $(git log -1 --pretty='%h %s')"
