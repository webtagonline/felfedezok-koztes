# felfedezok-hid – összekötő bővítmény

WordPress-bővítmény a felfedezok.hu és az explorersshop.hu webshopra. A köztes rendszer ezen keresztül veszi át
automatikusan a túrákat, rendeléseket és befizetéseket, a résztvevői adatlapokat (`rendeles` tábla), a vásárlókat
és a Mailster-adatokat (listák, feliratkozók, kampányok). A meglévő functions.php-kódhoz nem nyúl, az oldalon semmit nem módosít.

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

## Végpontok (csak olvasás)

| Útvonal | Tartalom |
|---|---|
| `/status` | bővítmény- és WooCommerce-verzió, van-e Mailster és `rendeles` tábla |
| `/products` | termékek változatokkal, kategóriákkal (`modified_after`, `ids`, lapozás) |
| `/orders` | rendelések tételekkel, fizetési változattal, visszatérítésekkel, Billingo-adatokkal |
| `/participants` | a `rendeles` tábla sorai (`after_id`, `ids`, `order_ids`) |
| `/customers` | WordPress-vásárlók |
| `/mailster/lists`, `/mailster/subscribers`, `/mailster/campaigns` | Mailster-adatok, kampánystatisztika |

## Telepítés

**felfedezok.hu** (ugyanazon a szerveren, mint a köztes rendszer): a `.env`-ben a `DEPLOY_WP_PLUGIN_DIR`
(pl. `/home/felfedezok/public_html/wp-content/plugins`) megadása után a `deploy.sh` minden frissítéskor bemásolja.
Első alkalommal a WordPressben be kell kapcsolni.

**explorersshop.hu** (másik szerver): a `felfedezok-hid.zip` feltöltése a Bővítmények > Új hozzáadása > Bővítmény feltöltése menüben.

Beállítás mindkét oldalon: WooCommerce > Felfedezők híd
- a köztes rendszer címe: `https://kikoto.felfedezok.hu`
- az oldal azonosítója: `felfedezok.hu` / `explorersshop.hu`
- a közös titkos kulcs (vagy a wp-config.php-ban: `define('FZHID_SECRET', '…');`)
- „Azonnali értesítés” bekapcsolva, majd „Kapcsolat tesztelése”.
