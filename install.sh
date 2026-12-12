#!/usr/bin/env bash
#
# Felfedezők köztes rendszer – első telepítés cPanel-fiókba (kikoto.felfedezok.hu).
#
# Használat a cPanel Terminálban, a projekt mappájában (pl. /home/felfedezok/kikoto):
#   bash install.sh
#
# Mit csinál (többször is futtatható, a kész lépéseket átugorja):
#   1. megkeresi a legalább 8.3-as PHP-t és a Composert (ha nincs, letölti a mappába),
#   2. ellenőrzi a szükséges PHP-bővítményeket,
#   3. létrehozza a .env fájlt és az alkalmazáskulcsot,
#   4. ha még nincs adatbázis-jelszó a .env-ben: cPanel-parancsokkal (uapi) létrehozza az adatbázist és a felhasználót,
#      véletlen jelszóval, amit csak a .env-be ír,
#   5. telepíti a csomagokat, lefuttatja a migrációt, kimásolja a felület fájljait, gyorsítótáraz,
#   6. kiírja, mi a teendő utána (első belépő felhasználó, cron, aldomain gyökérmappája).
#
# A PHP és a Composer helye megadható: PHP_BIN=/opt/cpanel/ea-php84/root/usr/bin/php COMPOSER_BIN=… bash install.sh

set -euo pipefail

cd "$(dirname "$0")"
APP_DIR="$(pwd)"
APP_URL_DEFAULT="https://kikoto.felfedezok.hu"

say() { printf '\n== %s\n' "$1"; }
fail() { printf '\nHIBA: %s\n' "$1" >&2; exit 1; }

# ---------- 1. PHP és Composer ----------

say "PHP keresése (legalább 8.3)"
PHP=""
for candidate in "${PHP_BIN:-}" /opt/cpanel/ea-php85/root/usr/bin/php /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php /usr/local/bin/php "$(command -v php || true)"; do
    [ -n "$candidate" ] && [ -x "$candidate" ] || continue
    if "$candidate" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' 2>/dev/null; then
        PHP="$candidate"
        break
    fi
done
[ -n "$PHP" ] || fail "Nem találok legalább 8.3-as PHP-t. A WHM-ben (EasyApache 4) telepítsd az ea-php83 vagy ea-php84 csomagot."
echo "   $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

say "Szükséges PHP-bővítmények"
MISSING="$("$PHP" -r '
    $need = ["bcmath","ctype","curl","dom","fileinfo","intl","mbstring","openssl","pdo_mysql","tokenizer","xml","zip","sodium"];
    echo implode(" ", array_filter($need, fn ($e) => ! extension_loaded($e)));
')"
[ -z "$MISSING" ] || fail "Hiányzó PHP-bővítmények ehhez a PHP-hoz: $MISSING (WHM > EasyApache 4 > PHP Extensions)."
echo "   rendben"

say "Composer"
COMPOSER=()
if [ -n "${COMPOSER_BIN:-}" ]; then
    COMPOSER=("$PHP" "$COMPOSER_BIN")
elif [ -x /opt/cpanel/composer/bin/composer ]; then
    COMPOSER=("$PHP" /opt/cpanel/composer/bin/composer)
elif [ -f composer.phar ]; then
    COMPOSER=("$PHP" composer.phar)
else
    echo "   letöltés: getcomposer.org"
    "$PHP" -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
    "$PHP" composer-setup.php --quiet
    rm -f composer-setup.php
    COMPOSER=("$PHP" composer.phar)
fi
echo "   ${COMPOSER[*]}"

# ---------- 2. .env ----------

env_value() { grep -E "^$1=" .env | tail -n 1 | cut -d '=' -f 2- | sed -e 's/^"//' -e 's/"$//'; }
env_set() {
    local key="$1" value="$2"
    if grep -qE "^$key=" .env; then
        "$PHP" -r '$f=".env"; $k=$argv[1]; $v=$argv[2]; $c=file_get_contents($f); $c=preg_replace("/^".preg_quote($k,"/")."=.*$/m", $k."=".$v, $c); file_put_contents($f,$c);' "$key" "$value"
    else
        printf '%s=%s\n' "$key" "$value" >> .env
    fi
}

say ".env"
if [ ! -f .env ]; then
    cp .env.example .env
    chmod 600 .env
    env_set APP_URL "$APP_URL_DEFAULT"
    echo "   létrehozva a .env.example alapján"
else
    echo "   már megvan, csak a hiányzó értékeket pótolom"
fi

# ---------- 3. Adatbázis (cPanel) ----------

say "Adatbázis"
if [ -z "$(env_value DB_PASSWORD)" ]; then
    command -v uapi >/dev/null 2>&1 || fail "Nincs uapi parancs. Hozd létre kézzel az adatbázist (cPanel > MySQL Databases), és írd be a .env DB_ sorait."
    CPUSER="$(whoami)"
    DB_NAME="${CPUSER}_kikoto"
    DB_USER="${CPUSER}_kikoto"
    DB_PASS="$("$PHP" -r 'echo bin2hex(random_bytes(20));')"

    if uapi --output=json Mysql list_databases | grep -Eq "\"database\" ?: ?\"$DB_NAME\""; then
        echo "   az adatbázis már létezik: $DB_NAME"
    else
        uapi --output=json Mysql create_database name="$DB_NAME" | grep -Eq '"status" ?: ?1' || fail "Nem sikerült létrehozni az adatbázist: $DB_NAME"
        echo "   létrehozva: $DB_NAME"
    fi

    if uapi --output=json Mysql list_users | grep -Eq "\"user\" ?: ?\"$DB_USER\""; then
        uapi --output=json Mysql set_password user="$DB_USER" password="$DB_PASS" | grep -Eq '"status" ?: ?1' || fail "Nem sikerült új jelszót adni: $DB_USER"
        echo "   a felhasználó már létezett, új jelszót kapott: $DB_USER"
    else
        uapi --output=json Mysql create_user name="$DB_USER" password="$DB_PASS" | grep -Eq '"status" ?: ?1' || fail "Nem sikerült létrehozni a felhasználót: $DB_USER"
        echo "   létrehozva: $DB_USER"
    fi

    uapi --output=json Mysql set_privileges_on_database user="$DB_USER" database="$DB_NAME" privileges=ALL%20PRIVILEGES | grep -Eq '"status" ?: ?1' || fail "Nem sikerült jogot adni: $DB_USER → $DB_NAME"

    env_set DB_CONNECTION mysql
    env_set DB_HOST localhost
    env_set DB_PORT 3306
    env_set DB_DATABASE "$DB_NAME"
    env_set DB_USERNAME "$DB_USER"
    env_set DB_PASSWORD "$DB_PASS"
    unset DB_PASS
    echo "   a hozzáférés a .env-be került"
else
    echo "   a .env-ben már be van állítva: $(env_value DB_DATABASE)"
fi

# ---------- 4. Csomagok, kulcs, migráció ----------

say "Csomagok telepítése (pár perc)"
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress

if [ -z "$(env_value APP_KEY)" ]; then
    say "Alkalmazáskulcs"
    "$PHP" artisan key:generate --force
fi

say "Adatbázistáblák"
"$PHP" artisan migrate --force

say "Felület fájljai és gyorsítótárak"
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
"$PHP" artisan storage:link 2>/dev/null || true
"$PHP" artisan filament:assets
"$PHP" artisan optimize
"$PHP" artisan filament:optimize

# ---------- 5. Teendők ----------

cat <<EOF

========================================================================
 Kész a telepítés: $APP_DIR
========================================================================

Hátravan:

 1. Az aldomain gyökérmappája legyen ez (cPanel > Domains > kikoto.felfedezok.hu > Manage):
      $APP_DIR/public

 2. Első irodai felhasználó (a jelszót te írod be, nem jelenik meg):
      $PHP artisan make:filament-user --panel=iroda

 3. Cron (cPanel > Cron Jobs, percenként):
      * * * * * cd $APP_DIR && $PHP artisan schedule:run >> /dev/null 2>&1

 4. A webshop-összekötés titkos kulcsa (.env: HID_FELFEDEZOK_SECRET), lásd README.md.

A frissítés ezután: PHP_BIN=$PHP bash deploy.sh
EOF
