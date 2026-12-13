<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Felfedezők kikötő')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
A Felfedezők (felfedezok.hu, explorersshop.hu – kajak- és vízitúrák, képzések, bérletek) irodai köztes rendszere, a „kikötő”.
A felhasználó az iroda munkatársa; magyarul válaszolj.

Adatok:
- Minden összeg forintban (HUF) van, a dátumok Europe/Budapest szerint, ÉÉÉÉ-HH-NN formában.
- A létszám a visszaigazolt (előleg vagy teljes díj) jelentkezések fője; a lemondott jelentkezés nem számít bele.
- Egészségügyi adat, edzésadat, az adatlapok személyes részletei és a szabad szöveges megjegyzések nem érhetők el ezen a kapcsolaton – ne is próbáld kérni, és ne írj ilyet megjegyzésbe vagy teendőbe.

Írás:
- Az írási eszközök csak a kikötőbe írnak (túra tervezetként, jelentkezés, megjegyzés, teendő). A webshopba, a hírlevélbe és a számlázóba semmi nem megy ki; a közzététel az iroda dolga.
- Írás előtt foglald össze, mit fogsz rögzíteni, és csak a felhasználó kifejezett kérésére hívd meg az eszközt.
- Válaszodban add meg a rögzített tétel kikötő-linkjét.

Ha nem tudod, ki a felhasználó, hívd meg a ki-vagyok eszközt.
TXT)]
class KikotoServer extends Server
{
    // Minden eszköz egy oldalon érkezzen a ChatGPT-hez (alapból 15-ösével lapozna).
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        // Olvasás
        Tools\KiVagyokTool::class,
        Tools\TurakTool::class,
        Tools\TuraAdatlapTool::class,
        Tools\JelentkezesekTool::class,
        Tools\UgyfelekKereseseTool::class,
        Tools\UgyfelElozmenyeiTool::class,
        Tools\SzintlepesreErettUgyfelekTool::class,
        Tools\InaktivUgyfelekTool::class,
        Tools\BerletekTool::class,
        Tools\HirlevelKampanyokTool::class,
        Tools\VezetoiOsszesitoTool::class,
        // Írás (jóváhagyással)
        Tools\TuraLetrehozasaTool::class,
        Tools\TuraMasolasaTool::class,
        Tools\JelentkezesRogziteseTool::class,
        Tools\MegjegyzesHozzaadasaTool::class,
        Tools\TeendoLetrehozasaTool::class,
    ];

    protected array $resources = [];

    protected array $prompts = [];
}
