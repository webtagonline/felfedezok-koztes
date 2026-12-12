# Felfedezők köztes rendszer

A felfedezok.hu és az explorersshop.hu túráinak, jelentkezéseinek, résztvevőinek és pénzügyeinek
közös nyilvántartása. Laravel 13 + Filament 5 + MySQL.

- **Irodai felület** (`/`): túrák telítettsége, résztvevők listája, naptár, teendők, befizetések,
  kézi bevételek és kiadások, csapatépítők, beállítások.
- **Túravezetői felület** (`/tv`): a túravezető saját túrái, résztvevők adatlappal, jelenlét.
- Később: híd-bővítmény a webshopokhoz (`bridge/`), egyszeri adatátvitel, MCP-végpont a ChatGPT-hez.

## Első telepítés (hugo.webtag.online, felfedezok fiók)

1. **Aldomain** a cPanelben: `iroda.felfedezok.hu`, a dokumentumgyökér `~/iroda/public`.
   Tesztpéldánynak ugyanígy: `teszt-iroda.felfedezok.hu` → `~/teszt-iroda/public`.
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

