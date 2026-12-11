# Híd-bővítmény (következő kör)

Ide kerül a `felfedezok-hid` WordPress-bővítmény, amely a felfedezok.hu és az explorersshop.hu webshopból
aláírt eseményeket küld a köztes rendszerbe (rendelés, állapotváltás, kitöltött adatlap, kuponfelhasználás),
és szűk végpontokat ad a köztes rendszernek (túra mentése vázlatként, Follow-Up levél, kupon, média,
Mailster-lista, függő rendelés a hátralékhoz).

A felfedezok.hu bővítményét a `deploy.sh` frissíti, ha a `.env`-ben meg van adva a `DEPLOY_WP_PLUGIN_DIR`.
Az explorersshop.hu másik szerveren fut, ott külön kell telepíteni.
