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
# cPanel alatt a PHP elérési útját a PHP_BIN változóval lehet megadni, például:
#   PHP_BIN=/opt/cpanel/ea-php83/root/usr/bin/php ./deploy.sh

set -euo pipefail

cd "$(dirname "$0")"

# PHP: a megadott, különben az első legalább 8.3-as cPanel-PHP.
PHP="${PHP_BIN:-}"
if [ -z "$PHP" ]; then
    for candidate in /opt/cpanel/ea-php85/root/usr/bin/php /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php "$(command -v php || true)"; do
        if [ -n "$candidate" ] && [ -x "$candidate" ] && "$candidate" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' 2>/dev/null; then
            PHP="$candidate"
            break
        fi
    done
fi
[ -n "$PHP" ] || { echo "Nincs legalább 8.3-as PHP (PHP_BIN=… ./deploy.sh)." >&2; exit 1; }

# Composer: a megadott, a cPanelé, vagy a telepítő által letöltött composer.phar.
if [ -n "${COMPOSER_BIN:-}" ]; then
    COMPOSER=("$PHP" "$COMPOSER_BIN")
elif [ -x /opt/cpanel/composer/bin/composer ]; then
    COMPOSER=("$PHP" /opt/cpanel/composer/bin/composer)
else
    COMPOSER=("$PHP" composer.phar)
fi
BRANCH="${DEPLOY_BRANCH:-main}"

env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d '=' -f 2- | sed -e 's/^"//' -e 's/"$//'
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
DB_NAME="$(env_value DB_DATABASE)"
if [ -n "$DB_NAME" ] && command -v mysqldump >/dev/null 2>&1; then
    CNF="$(mktemp)"
    chmod 600 "$CNF"
    printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' \
        "$(env_value DB_USERNAME)" "$(env_value DB_PASSWORD)" "$(env_value DB_HOST)" "$(env_value DB_PORT)" > "$CNF"
    STAMP="$(date +%Y%m%d-%H%M%S)"
    mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$DB_NAME" | gzip > "$BACKUP_DIR/$DB_NAME-$STAMP.sql.gz"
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
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "== Adatbázis-változások"
"$PHP" artisan migrate --force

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
