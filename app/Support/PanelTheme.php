<?php

namespace App\Support;

use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;

/**
 * Közös megjelenés mindkét panelnek: a Horizon UI admin-sablon (Figma) elrendezése és tipográfiája,
 * a felfedezok.hu kiemelő pirosával. A részletek a resources/css/felfedezok-theme.css fájlban vannak.
 */
class PanelTheme
{
    /** A felfedezok.hu kiemelő színe (gombok, aktív menüpont). */
    public const BRAND = '#f9001f';

    /** Horizon UI szürkéskék alapszíne; ebből készül a szürke árnyalatsor. */
    public const GRAY = '#707eae';

    public static function apply(Panel $panel): Panel
    {
        return $panel
            ->colors([
                'primary' => Color::hex(self::BRAND),
                'gray' => Color::hex(self::GRAY),
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'info' => Color::Sky,
            ])
            ->font('DM Sans')
            ->brandLogo(config('felfedezok.logo_url'))
            ->brandLogoHeight('2.75rem')
            ->favicon(config('felfedezok.favicon_url'))
            ->sidebarWidth('18rem')
            ->maxContentWidth(Width::Full)
            ->darkMode(false);
    }
}
