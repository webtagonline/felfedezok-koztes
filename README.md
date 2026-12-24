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

## Angol oldal és közös helykezelés

Az explorerskayaking.com a felfedezok.hu túráinak angol változatát árulja; a kettőt a köztes rendszer köti össze
(részletek és a bővítmény kapcsolói: `bridge/README.md`).

Beállítás:
1. Az angol oldalra is felkerül a `felfedezok-hid` bővítmény (azonosító: `explorerskayaking.com`, saját titkos kulcs).
2. `.env`: `HID_EXPLORERSKAYAKING_SECRET=…` és `OPENAI_API_KEY=…` (a fordítás díját az OpenAI fogyasztás szerint számlázza,
   a ChatGPT-előfizetés nem fedezi). A modell: `OPENAI_MODEL`.
3. A bővítményben a kívánt funkciók bekapcsolása: a magyar oldalon „Túrák továbbküldése fordításra”, az angolon
   „Lefordított túrák fogadása”; a közös helykezeléshez mindkettőn „Szabad helyek lekérdezése rendeléskor”.
4. A készlet visszaírásához (nem kötelező): `HID_FELFEDEZOK_PUSH_STOCK=true`, `HID_EXPLORERSKAYAKING_PUSH_STOCK=true`, és a
   bővítményben „Készlet módosítása a köztes rendszerből”.

Működés:
- **Fordítás**: a magyar termék szerkesztőjéből indul („Küldés fordításra”). A `hid:forditas` percenként feldolgozza a sort:
  lefordítja, vázlatként és ár nélkül feltölti, és a két termék szerkesztőjét összelinkeli. A szöveg és az EUR-ár az angol
  oldalon szerkeszthető, a köztes rendszer nem írja felül. A dátum és a képek követik a magyart. A hangnem és a szószedet:
  `resources/forditas/hangnem.md`, `szoszedet.md`. A túra adatlapján az „Angol oldal” rész mutatja az állapotot.
- **Közös helykezelés**: szabad hely = maximális létszám − helyet foglaló jelentkezések − a pénztárban zárolt helyek
  (`HID_HOLD_MINUTES`, alapból 30 perc). Csak azoknál a túráknál él, ahol a maximális létszám meg van adva. Az előleg és a
  teljes díj foglal helyet, a további részlet nem. Túlfoglalásnál (pl. ellenőrzés nélkül átengedett rendelés) teendő készül.
- **Angol rendelések**: ugyanabba a túrába kerülnek jelentkezésként; az EUR-befizetés forintra váltva, az eredeti összeggel és
  árfolyammal (ha a napra nincs árfolyam: `FELFEDEZOK_EUR_ARFOLYAM`, a befizetés megjegyzésében jelölve).
- `hid:keszlet` percenként kiküldi a megváltozott szabad helyszámot (ahol be van kapcsolva), félóránként mindet újra.

## Tesztek

`php artisan test` (SQLite, memóriában). A GitHubon minden feltöltésnél lefutnak, MySQL-en is (`.github/workflows/tests.yml`).

## Kétlépcsős azonosítás

Mindkét felületen (iroda, túravezetők) kötelező a kétlépcsős azonosítás hitelesítő alkalmazással
(Google Authenticator, Microsoft Authenticator, 1Password, Authy …).

- Első belépéskor a rendszer QR-kódot mutat: ezt kell beolvasni az alkalmazással, majd beírni a 6 jegyű kódot.
  Ekkor 8 tartalékkódot is ad – ezeket érdemes biztonságos helyre elmenteni (egy kód egyszer használható, ha a telefon nincs kéznél).
- Utána minden belépésnél a jelszó után a 6 jegyű kódot kéri. A profiloldalon kikapcsolni nem lehet (kötelező), de új tartalékkódokat lehet kérni.
- Elveszett vagy cserélt telefon: az iroda a Felhasználók listában a „Kétlépcsős visszaállítása” gombbal törli, a következő belépéskor újra be kell állítani.
- Ha az egyetlen irodai felhasználó zárta ki magát: `php artisan felfedezok:ketlepcsos-torles email@cim.hu`
- A titkos kulcs és a tartalékkódok titkosítva tárolódnak, a naplóba csak annyi kerül, hogy beállították vagy visszaállították.

**Átmeneti kikapcsolás.** A szerveren a `.env` fájlba: `FELFEDEZOK_KETLEPCSOS=false`, majd `bash deploy.sh` (vagy `php artisan config:cache`).
Ekkor belépéskor nem kér kódot, és nem kéri a beállítását sem; a már beállított kulcsok megmaradnak, visszakapcsoláskor újra érvényesek.
Amíg ki van kapcsolva, a ChatGPT-kapcsolat mindenkinél szünetel, és a felület tetején sárga figyelmeztetés látszik.
Visszakapcsolás: `FELFEDEZOK_KETLEPCSOS=true` (vagy a sor törlése), majd újra `bash deploy.sh`.


## ChatGPT-kapcsolat (MCP)

A kikötő MCP-szervere: **https://kikoto.felfedezok.hu/mcp** (Laravel MCP + Passport, OAuth 2.1).
A ChatGPT a felhasználó nevében dolgozik: belépés a kikötő saját belépőoldalán (jelszó + 2FA), utána egy
„Engedélyezem” gomb. Csak **aktív irodai felhasználó, beállított kétlépcsős azonosítással** használhatja;
ezt minden egyes hívásnál újra ellenőrzi (letiltás, szerepváltás, 2FA-visszaállítás azonnal elvágja).

Eszközök:

| Olvasás (jóváhagyás nélkül) | Írás (a ChatGPT rákérdez) |
|---|---|
| `ki-vagyok`, `turak`, `tura-adatlap`, `jelentkezesek`, `ugyfelek-keresese`, `ugyfel-elozmenyei`, `szintlepesre-erett-ugyfelek`, `inaktiv-ugyfelek`, `berletek`, `hirlevel-kampanyok`, `vezetoi-osszesito` | `tura-letrehozasa` (tervezet), `tura-masolasa` (tervezet, új dátum), `jelentkezes-rogzitese` (telefonos/e-mailes), `megjegyzes-hozzaadasa`, `teendo-letrehozasa` |

Szabályok:
- Az írás csak a kikötőbe megy; a webshopba, a Mailsterbe, a Billingóba nem ír semmit. Az új túra „Tervezett”, a webshop-terméket az iroda hozza létre.
- Egészségügyi adat, edzésadat, az adatlapok személyes részletei és a szabad szöveges megjegyzések (belső / ügyfél / logisztikai) **nem mennek ki** (`app/Mcp/Support/Present.php`, teszt: `tests/Feature/McpTest.php`).
- Minden hívás a Naplóba kerül „ChatGPT” fajtával, „Név (ChatGPT)” szereplővel; az általa rögzített változások is.
- A Felhasználók listában látszik, kinek van élő ChatGPT-kapcsolata, és a „ChatGPT-kapcsolat bontása” gombbal azonnal megszüntethető.

Telepítés a szerveren: a `deploy.sh` mindent elvégez (új csomagok, táblák, `passport:keys` egyszer). A kulcsok a `storage/oauth-*.key` fájlokban vannak – ezeket ne töröld, különben minden ChatGPT-kapcsolatot újra kell engedélyezni.

Beállítás a ChatGPT-ben (Business; csak admin/tulajdonos):
1. Workspace settings → Permissions & roles → **Developer mode / Create custom MCP connectors** bekapcsolása; utána a saját Settings → Apps → Advanced settings alatt is.
2. Settings → Apps → **Create**: név „Felfedezők kikötő”, MCP Server URL `https://kikoto.felfedezok.hu/mcp`, Authentication **OAuth** (a többi mező üresen marad: a ChatGPT magát regisztrálja).
3. A felugró ablakban belépés a kikötőbe (2FA), majd **Engedélyezem**. A ChatGPT beolvassa az eszközöket.
4. Kipróbálás egy új beszélgetésben (az alkalmazást kiválasztva), majd Workspace settings → Apps → Drafts → **Publish**, hogy az iroda többi tagja is használhassa. Mindenki a saját kikötő-belépésével engedélyezi magának.

Ha új eszköz jön (frissítés után), a ChatGPT-ben az alkalmazás Manage → **Refresh** kell, mert az eszközlistát pillanatképként tárolja.
