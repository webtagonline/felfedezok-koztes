# felfedezok-hid – összekötő bővítmény

WordPress-bővítmény a felfedezok.hu, az explorersshop.hu és az explorerskayaking.com webshopra. A köztes rendszer ezen
keresztül veszi át automatikusan a túrákat, rendeléseket és befizetéseket, a résztvevői adatlapokat (`rendeles` tábla),
a vásárlókat és a Mailster-adatokat (listák, feliratkozók, kampányok). A meglévő functions.php-kódhoz nem nyúl.

Alapállapotban az oldalon semmit nem módosít: csak olvasható. Az 1.1-es verziótól négy, **egyenként kapcsolható** funkció
tud ennél többet (lásd „Kapcsolható funkciók”); mind kikapcsolva települ.

## Hogyan működik

1. **Azonnali értesítés.** Rendelés, fizetés, visszatérítés, termékmentés, a „Túráim” oldalon kitöltött adatlap,
   Mailster-feliratkozó és -kampány esetén a bővítmény aláírt üzenetben szól a köztes rendszernek
   (`POST https://kikoto.felfedezok.hu/api/hid/events`): csak azt, hogy mi változott. Ha a köztes rendszer nem érhető el,
   az értesítés sorba kerül, és a WP-cron ötpercenként újrapróbálja.
2. **Lekérés.** A köztes rendszer az értesítés után aláírt kéréssel lekéri a tételt
   (`/wp-json/felfedezok-hid/v1/orders?ids=…` stb.), és beolvassa.
3. **Biztonsági háló.** A köztes rendszer negyedóránként maga is rákérdez a változásokra (`php artisan hid:sync`),
   így akkor sem marad ki semmi, ha egy értesítés elveszett (pl. a Mailster-feliratkozók egy részét a functions.php
   közvetlenül írja az adatbázisba, ott nincs értesítés).

Mindkét irányban HMAC-SHA256 aláírás védi a kéréseket (közös titkos kulcs, legfeljebb 5 perces időbélyeg).
A végpontok aláírás nélkül bejelentkezett WordPress-felhasználónak sem adnak adatot.

**Miről szól egy oldal (1.2.1-től).** A köztes rendszer minden válaszában megmondja, mely értesítéseket kéri az adott
oldaltól, a bővítmény ezt megjegyzi, és a többit el sem küldi. A túrás oldal és az angol társoldal mindenről szól;
a bolt (explorersshop.hu) csak a rendelésekről és a hírlevélről, így a készletimport termékmentései nem terhelik
sem a boltot, sem a köztes rendszert. Régebbi bővítménytől a nem kért értesítést a köztes rendszer eldobja.

## Kapcsolható funkciók (1.1)

WooCommerce > Felfedezők híd, mind külön pipa, alapból kikapcsolva. A `wp-config.php`-ban rögzíthetők is
(`define('FZHID_STOCK_CHECK', false);` stb.), akkor a felületen nem állíthatók.

| Funkció | Hol kell | Mit csinál |
|---|---|---|
| **Szabad helyek lekérdezése rendeléskor** (`stock_check`) | magyar és angol oldal | A megrendelés gombnál megkérdezi a köztes rendszert, van-e hely, és a fizetés idejére (30 perc) zárolja. Ha nincs elég hely, a vevő még fizetés előtt üzenetet kap. |
| **Készlet módosítása a köztes rendszerből** (`stock_write`) | magyar és angol oldal | A köztes rendszer a túratermékek készletét a közös szabad helyszámra állítja (betelt túra: „elfogyott”; a további részlet fizethető marad). Más termékhez nem nyúl. |
| **Túrák továbbküldése fordításra** (`translate`) | magyar oldal | A termék szerkesztőjében „Angol változat” doboz: „Küldés fordításra”, állapot, és ha elkészült, link az angol termék szerkesztőjére. A terméklistában tömeges művelet is. |
| **Lefordított túrák fogadása** (`receive`) | angol oldal | A köztes rendszer vázlatként, **ár nélkül** létrehozza a lefordított túrát (szöveg, képek, változatok). A terméken „Eredeti túra” doboz, link vissza a magyar termékre. |

**Ha a köztes rendszer nem érhető el** (hiba, időtúllépés 3 mp után): a rendelés **átmegy**, a rendelésre megjegyzés kerül,
és figyelmeztető e-mail megy a beállított címre (üresen az oldal admin címére). A következő egy percben a bővítmény nem
próbálkozik újra, hogy a pénztár ne lassuljon.

**Fordítás menete.** Magyar szerkesztő → „Küldés fordításra” → a köztes rendszer sorba teszi, percenként feldolgozza
(`hid:forditas`): lekéri a teljes terméket, az OpenAI-jal lefordítja (hangnem és szószedet: `resources/forditas/`),
és vázlatként feltölti az angol oldalra. Az angol oldal visszaadja a termék szerkesztőlinkjét, ezt a köztes rendszer
visszaküldi a magyar oldalnak. Ezután:
- a **szöveget és az EUR-árat az angol oldalon szerkesztik**; a köztes rendszer a címhez, a leíráshoz, az árhoz és a
  közzétételhez többé nem nyúl (csak külön megerősített „Újrafordítás”-nál írja felül a szöveget, az árat akkor sem);
- a **dátum és a képek** maguktól követik a magyar terméket; ha a magyar szöveg változott, az angol terméken jelzés látszik;
- az angol oldal **rendelései** ugyanabba a túrába kerülnek, mint a magyaréi (euróban, forintra váltva).

További beállítások ugyanott: figyelmeztető e-mail címe; a társoldal címe (a linkek és az átvett képek csak erről a
címről fogadhatók el); a fogadott túrák termékkategóriája; a túra dátumának megjelenítése a termékoldalon
(a fogadott túrák címében nincs dátum, shortcode is van: `[fzhid_tour_date]`).

A köztes rendszer oldalán: `.env` → `HID_EXPLORERSKAYAKING_SECRET`, `OPENAI_API_KEY`, és ha a készletet is írja:
`HID_FELFEDEZOK_PUSH_STOCK=true` / `HID_EXPLORERSKAYAKING_PUSH_STOCK=true`. A közös helykezelés csak azoknál a túráknál
él, amelyeknek a köztes rendszerben meg van adva a **maximális létszáma**; a többinél a webshop saját készlete dönt.

## Végpontok (olvasás)

| Útvonal | Tartalom |
|---|---|
| `/status` | bővítmény- és WooCommerce-verzió, van-e Mailster és `rendeles` tábla |
| `/products` | termékek változatokkal, kategóriákkal (`modified_after`, `ids`, lapozás) |
| `/orders` | rendelések tételekkel, fizetési változattal, visszatérítésekkel, Billingo-adatokkal; 1.2.0-tól a rendelésből generált kuponokkal (Smart Coupons: ajándékutalvány, bérletalkalom) és a felhasznált kuponok állapotával |
| `/coupon-orders` | azoknak a rendeléseknek az azonosítói, amelyekből kupon keletkezett (a korábbi utalványok egyszeri átvételéhez; 1.2.0-tól) |
| `/participants` | a `rendeles` tábla sorai (`after_id`, `ids`, `order_ids`) |
| `/customers` | WordPress-vásárlók |
| `/mailster/lists`, `/mailster/subscribers`, `/mailster/campaigns` | Mailster-adatok, kampánystatisztika |
| `/products/{id}/full` | egy termék teljes tartalma a fordításhoz (leírás, képek, választók, változatok) |

Írás (POST, csak ha a hozzá tartozó funkció be van kapcsolva; különben 403):

| Útvonal | Funkció | Tartalom |
|---|---|---|
| `/products` | `receive` | lefordított túra létrehozása vázlatként / dátum és képek frissítése |
| `/stock` | `stock_write` | túratermékek készlete a szabad helyek számára |
| `/links` | `translate` | a társoldali termék linkje és a fordítás állapota a szerkesztőbe |

A bővítmény hívásai a köztes rendszer felé (aláírva): `/api/hid/events`, `/api/hid/seats/hold`, `/api/hid/seats/release`,
`/api/hid/translate`.

## Telepítés

**felfedezok.hu** (ugyanazon a szerveren, mint a köztes rendszer): a `.env`-ben a `DEPLOY_WP_PLUGIN_DIR`
(pl. `/home/felfedezok/public_html/wp-content/plugins`) megadása után a `deploy.sh` minden frissítéskor bemásolja.
Első alkalommal a WordPressben be kell kapcsolni.

**explorersshop.hu, explorerskayaking.com** (másik szerver): a `felfedezok-hid.zip` feltöltése a Bővítmények > Új hozzáadása > Bővítmény feltöltése menüben.

Beállítás minden oldalon: WooCommerce > Felfedezők híd
- a köztes rendszer címe: `https://kikoto.felfedezok.hu`
- az oldal azonosítója: `felfedezok.hu` / `explorersshop.hu` / `explorerskayaking.com`
- a közös titkos kulcs (vagy a wp-config.php-ban: `define('FZHID_SECRET', '…');`)
- „Azonnali értesítés” bekapcsolva, majd „Kapcsolat tesztelése”.
