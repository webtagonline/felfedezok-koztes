# Felfedezők köztes rendszer

A felfedezok.hu és az explorersshop.hu túráinak, jelentkezéseinek, résztvevőinek és pénzügyeinek
közös nyilvántartása. Laravel 13 + Filament 5 + MySQL.

- **Irodai felület** (`/`): túrák telítettsége, résztvevők listája, naptár, teendők, befizetések,
  kézi bevételek és kiadások, csapatépítők, beállítások.
- **Túravezetői felület** (`/tv`): a túravezető saját túrái, résztvevők adatlappal, jelenlét.
- Később: híd-bővítmény a webshopokhoz (`bridge/`), egyszeri adatátvitel, MCP-végpont a ChatGPT-hez.

## Első telepítés (hugo.webtag.online, felfedezok fiók)

1. **Aldomain** a cPanelben: `kikoto.felfedezok.hu`, a dokumentumgyökér `~/iroda/public`.
   Tesztpéldánynak ugyanígy: `teszt-kikoto.felfedezok.hu` → `~/teszt-iroda/public`.
2. **Adatbázis** a cPanel MySQL-varázslóval: `felfedezok_koztes` adatbázis és felhasználó, minden jog.
3. **PHP 8.3 vagy újabb** az aldomainhez (MultiPHP Manager), bővítmények: `intl`, `pdo_mysql`, `mbstring`, `zip`.
4. **Deploy-kulcs**: a fiókban `ssh-keygen -t ed25519 -f ~/.ssh/koztes_deploy`, a nyilvános kulcsot
   a GitHub-tároló Settings → Deploy keys részébe, csak olvasási joggal.
5. **Klónozás és beállítás** SSH-n:

   ```bash
   cd ~
   GIT_SSH_COMMAND='ssh -i ~/.ssh/koztes_deploy' git clone git@github.com:webtagonline/felfedezok-koztes.git iroda
   cd iroda
   git config core.sshCommand 'ssh -i ~/.ssh/koztes_deploy'
   cp .env.example .env            # majd töltsd ki: DB_PASSWORD, MAIL_*, APP_URL
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan make:filament-user  # az első irodai fiók
   chmod +x deploy.sh
   ```

6. **Cron** (cPanel → Cron Jobs), percenként:

   ```
   * * * * * cd ~/iroda && php artisan schedule:run >> /dev/null 2>&1
   ```

   Ez futtatja naponta 5:10-kor a Billingo-szinkront is.

7. **Billingo** (havi bevétel): a `.env`-be a `BILLINGO_API_KEY_TURA` (és ha a SHOP külön fiókban számláz,
   a `BILLINGO_API_KEY_SHOP`) kulcs kerül. Az első feltöltés visszamenőleg:

   ```
   php artisan billingo:sync --from=2026-01-01
   ```

## Frissítés

```bash
cd ~/iroda && ./deploy.sh
```

A `deploy.sh` karbantartási módba teszi az oldalt, menti az adatbázist (`~/koztes-mentesek`, az utolsó 14),
letölti a változást, telepíti a csomagokat, lefuttatja a migrációt, újraépíti a gyorsítótárat,
és ha a `.env`-ben meg van adva a `DEPLOY_WP_PLUGIN_DIR`, frissíti a híd-bővítményt.

## Fejlesztés helyben

```bash
composer install
cp .env.example .env && php artisan key:generate
# helyben SQLite is jó: DB_CONNECTION=sqlite
php artisan migrate --seed --seeder=DemoSeeder
php artisan serve
php artisan test
```

A `DemoSeeder` bemutató túrákat, vendégeket és két tesztfiókot hoz létre
(`iroda@example.test` / `tv@example.test`, jelszó: `jelszo123`). Élesben nem futtatandó.

## Adatvédelem

A résztvevők egészségügyi megjegyzése titkosítva tárolódik (`APP_KEY`), és nem kerül ki az MCP-végponton.
Az `APP_KEY` elvesztése esetén ez az adat nem olvasható vissza: a `.env` legyen benne a szervermentésben.

## Megjelenés

A két panel a Horizon UI admin-sablon (Figma) elrendezését követi, a felfedezok.hu kiemelő pirosával (`#f9001f`):
fehér oldalsáv logóval és piros jelzősávval az aktív menüpontnál, világos szürkéskék háttér, 20 px-es lekerekített kártyák,
DM Sans betű. A színek az `app/Support/PanelTheme.php`-ban, a részletek a `resources/css/felfedezok-theme.css`-ben vannak.
A CSS-t a `php artisan filament:assets` másolja a `public/` alá (a `deploy.sh` ezt minden frissítéskor lefuttatja).
A logó címe a `.env`-ben átírható: `FELFEDEZOK_LOGO_URL`.

## Első telepítés: kikoto.felfedezok.hu (cPanel, felfedezok fiók)

Az alkalmazás a `/home/felfedezok/kikoto` mappába kerül (nem a public_html alá, hogy a .env ne legyen elérhető);
az aldomain gyökérmappája a `kikoto/public`. Az adatbázist előre kell létrehozni (üresen), az install.sh csak a
saját mappájában és ebben az adatbázisban dolgozik: nem hoz létre adatbázist, nem nyúl a PHP-hoz és a szerver más részéhez.

    cp .env.example .env      # DB_DATABASE, DB_USERNAME, DB_PASSWORD kitöltése
    bash install.sh

Frissítés később: `bash deploy.sh`.

## Webshop-összekötés és az eddigi adatok átvétele

A `bridge/felfedezok-hid` WordPress-bővítmény hozza át automatikusan a túrákat, rendeléseket, befizetéseket,
résztvevői adatlapokat és a Mailster-adatokat (részletek: `bridge/README.md`).

1. Titkos kulcs készítése: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`
2. A `.env`-be: `HID_FELFEDEZOK_SECRET=…` (és ha az explorersshop.hu is csatlakozik: `HID_EXPLORERSSHOP_SECRET=…`)
3. A WordPressben (WooCommerce > Felfedezők híd) ugyanez a kulcs, a köztes rendszer címe és az oldal azonosítója; „Kapcsolat tesztelése”.
4. Ellenőrzés innen: `php artisan hid:status`
5. Próbafuttatás, semmit nem ment: `php artisan hid:migrate --dry-run`
6. Az eddigi adatok átvétele: `php artisan hid:migrate` – bármikor megismételhető, nem duplikál.

Ezután a változások maguktól jönnek: azonnal az értesítésekkel, és negyedóránként a `hid:sync` ellenőrzi, hogy semmi nem maradt-e ki.
Az állapot a felületen: Beállítások > Webshop-összekötés („Szinkron most” gomb is van).

Mi honnan jön:
- **túra**: a dátummal kezdődő nevű WooCommerce-termék (név, időpont, ár, előleg, kategóriák → típus, tengeri, szint). Az iroda saját beállításait (minimum, túravezetők, szállás, megjegyzések) nem írja felül.
- **jelentkezés és befizetés**: a rendelés túratétele (ügyfél + túra = egy jelentkezés; előleg, 2. részlet, teljes díj külön befizetés; visszatérítés negatív tétel). Lemondott rendelés befizetése törlődik.
- **résztvevő**: a `rendeles` tábla sora (Adatlap azonosító szerint); a klubhajót, szobát, transzfert, elbírálást az iroda állítja, azt a webshop nem írja felül.
- **bérlet**: a bérlettermék rendelése; minden más (felszerelés, explorersshop.hu) a Webshop-rendelések közé kerül.
- **hírlevél**: Mailster-listák, -feliratkozók, -kampányok eredményekkel (csak megtekintés); az ügyfél hírlevél-jelzője a feliratkozásból frissül.

## Kétlépcsős azonosítás

Mindkét felületen (iroda, túravezetők) kötelező a kétlépcsős azonosítás hitelesítő alkalmazással
(Google Authenticator, Microsoft Authenticator, 1Password, Authy …).

- Első belépéskor a rendszer QR-kódot mutat: ezt kell beolvasni az alkalmazással, majd beírni a 6 jegyű kódot.
  Ekkor 8 tartalékkódot is ad – ezeket érdemes biztonságos helyre elmenteni (egy kód egyszer használható, ha a telefon nincs kéznél).
- Utána minden belépésnél a jelszó után a 6 jegyű kódot kéri. A profiloldalon kikapcsolni nem lehet (kötelező), de új tartalékkódokat lehet kérni.
- Elveszett vagy cserélt telefon: az iroda a Felhasználók listában a „Kétlépcsős visszaállítása” gombbal törli, a következő belépéskor újra be kell állítani.
- Ha az egyetlen irodai felhasználó zárta ki magát: `php artisan felfedezok:ketlepcsos-torles email@cim.hu`
- A titkos kulcs és a tartalékkódok titkosítva tárolódnak, a naplóba csak annyi kerül, hogy beállították vagy visszaállították.

