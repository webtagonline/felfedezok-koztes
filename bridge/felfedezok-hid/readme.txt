=== Felfedezők híd ===
Stable tag: 1.1.0
Requires PHP: 7.4

Összekötő a webshop (felfedezok.hu, explorersshop.hu) és a Felfedezők köztes rendszer között.

== Mit csinál? ==

* Aláírással védett, csak olvasható végpontok a köztes rendszernek (/wp-json/felfedezok-hid/v1/…):
  status, products, orders, participants (a rendeles tábla), customers, mailster/lists, mailster/subscribers, mailster/campaigns.
* Változáskor (rendelés, fizetés, visszatérítés, termék, kitöltött résztvevői adatlap, Mailster-feliratkozó, kampány)
  azonnal szól a köztes rendszernek. Ha az nem érhető el, a sorból ötpercenként újrapróbálja.
* Alapállapotban az oldalon semmit nem módosít, a meglévő functions.php-kódhoz nem nyúl.

== Kapcsolható funkciók (1.1) ==

WooCommerce > Felfedezők híd. Mind külön kapcsolható, alapból kikapcsolva:

* Szabad helyek lekérdezése rendeléskor: a megrendelésnél megkérdezi a köztes rendszert, van-e hely a túrán.
  Ha a köztes rendszer nem érhető el, a rendelés átmegy, és figyelmeztető e-mail megy az adminnak.
* Készlet módosítása a köztes rendszerből: a túratermékek készlete a közös szabad helyszámot követi.
* Túrák továbbküldése fordításra (magyar oldal): „Küldés fordításra” gomb a termék szerkesztőjében;
  ha elkészült, link az angol termékre.
* Lefordított túrák fogadása (angol oldal): a köztes rendszer vázlatként, ár nélkül létrehozza a lefordított túrát;
  a terméken link vissza a magyar eredetire. A szöveget és az árat az angol oldalon szerkesztitek.

== Beállítás ==

1. Bővítmények > Új hozzáadása > Bővítmény feltöltése: felfedezok-hid.zip, majd bekapcsolás.
2. WooCommerce > Felfedezők híd: a köztes rendszer címe (https://kikoto.felfedezok.hu), az oldal azonosítója
   (felfedezok.hu, explorersshop.hu vagy explorerskayaking.com), a közös titkos kulcs, és az „Azonnali értesítés” bekapcsolása.
   A kulcs a wp-config.php-ba is tehető: define('FZHID_SECRET', '…');
3. „Kapcsolat tesztelése” gomb.

A titkos kulcs ugyanaz legyen, mint a köztes rendszer .env fájljában (HID_FELFEDEZOK_SECRET vagy HID_EXPLORERSSHOP_SECRET).
