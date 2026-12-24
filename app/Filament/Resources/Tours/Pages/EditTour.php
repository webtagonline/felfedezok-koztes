<?php

namespace App\Filament\Resources\Tours\Pages;

use App\Filament\Resources\Tours\TourResource;
use App\Filament\Resources\Tours\Widgets\TourFinanceOverview;
use App\Models\Tour;
use App\Support\HidSites;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTour extends EditRecord
{
    protected static string $resource = TourResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A túra oldala a webshopban, új ablakban.
            Action::make('webshop')
                ->label('Túra a webshopban')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (Tour $record) => $record->woo_url, shouldOpenInNewTab: true)
                ->visible(fn (Tour $record) => filled($record->woo_url)),
            // Ugyanennek a terméknek a szerkesztője a WordPressben, új ablakban.
            Action::make('webshop_szerkesztes')
                ->label('Szerkesztés a webshopban')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn (Tour $record) => self::wpEditUrl($record), shouldOpenInNewTab: true)
                ->visible(fn (Tour $record) => self::wpEditUrl($record) !== null),
            // Az angol oldalra feltöltött változat szerkesztője, ha van.
            Action::make('angol')
                ->label('Angol változat')
                ->icon('heroicon-o-language')
                ->color('gray')
                ->url(fn (Tour $record) => $record->publications->first()?->edit_url, shouldOpenInNewTab: true)
                ->visible(fn (Tour $record) => filled($record->publications->first()?->edit_url)),
            DeleteAction::make(),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [TourFinanceOverview::class];
    }

    private static function wpEditUrl(Tour $tour): ?string
    {
        $base = HidSites::value($tour->source_site, 'url');

        return $base && $tour->woo_product_id
            ? rtrim((string) $base, '/').'/wp-admin/post.php?post='.(int) $tour->woo_product_id.'&action=edit'
            : null;
    }
}
