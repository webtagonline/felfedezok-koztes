#!/usr/bin/env bash
#
# Felfedezők köztes rendszer – első telepítés (kikoto.felfedezok.hu).
#
# Csak ebben a mappában dolgozik, és csak a .env-ben megadott adatbázisba ír (a saját tábláit hozza létre).
# Nem hoz létre adatbázist, nem ellenőrzi és nem telepíti a PHP-t vagy a PHP-bővítményeket, a szerveren máshoz nem nyúl.
#
# Előtte:  cp .env.example .env   és a .env DB_ sorainak kitöltése (a már létrehozott, ÜRES adatbázis adataival).
# Futtatás a projekt mappájában:  bash install.sh
# Más PHP használata:  PHP_BIN=/opt/cpanel/ea-php84/root/usr/bin/php bash install.sh

set -euo pipefail

cd "$(dirname "$0")"
APP_DIR="$(pwd)"
PHP="${PHP_BIN:-php}"

say() { printf '\n== %s\n' "$1"; }
fail() { printf '\nHIBA: %s\n' "$1" >&2; exit 1; }
env_value() { grep -E "^$1=" .env | tail -n 1 | cut -d '=' -f 2- | sed -e 's/^"//' -e 's/"$//'; }

say ".env ellenőrzése"
[ -f .env ] || fail "Nincs .env. Előbb: cp .env.example .env, majd töltsd ki a DB_ sorokat."
chmod 600 .env
[ -n "$(env_value DB_DATABASE)" ] && [ -n "$(env_value DB_USERNAME)" ] && [ -n "$(env_value DB_PASSWORD)" ] \
    || fail "A .env-ben hiányzik a DB_DATABASE, DB_USERNAME vagy DB_PASSWORD."
echo "   adatbázis: $(env_value DB_DATABASE)"

say "Composer"
# A cPanel saját Composere; ha nincs, a composer.phar ebbe a mappába töltődik le (máshova nem).
if [ -n "${COMPOSER_BIN:-}" ]; then
    COMPOSER=("$PHP" "$COMPOSER_BIN")
elif [ -x /opt/cpanel/composer/bin/composer ]; then
    COMPOSER=("$PHP" /opt/cpanel/composer/bin/composer)
else
    if [ ! -s composer.phar ]; then
        rm -f composer.phar
        if command -v curl >/dev/null 2>&1; then
            curl -fsSL -o composer.phar https://getcomposer.org/download/latest-stable/composer.phar || true
        fi
        [ -s composer.phar ] || "$PHP" -r "@copy('https://getcomposer.org/download/latest-stable/composer.phar', 'composer.phar');" || true
        [ -s composer.phar ] || fail "Nem sikerült letölteni a Composert. Töltsd le kézzel: curl -sSL -o composer.phar https://getcomposer.org/download/latest-stable/composer.phar"
    fi
    COMPOSER=("$PHP" composer.phar)
fi
echo "   ${COMPOSER[*]}"

# ---------- 4. Csomagok, kulcs, migráció ----------

say "Csomagok telepítése (pár perc)"
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress

if [ -z "$(env_value APP_KEY)" ]; then
    say "Alkalmazáskulcs"
    "$PHP" artisan key:generate --force
fi

say "Adatbázistáblák"
"$PHP" artisan migrate --force

# A ChatGPT-kapcsolat (OAuth) aláírókulcsai: csak egyszer készülnek, a storage mappában maradnak.
[ -f storage/oauth-private.key ] || "$PHP" artisan passport:keys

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
