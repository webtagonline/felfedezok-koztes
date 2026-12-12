<?php

namespace App\Filament\Resources\NewsletterCampaigns;

use App\Filament\Resources\NewsletterCampaigns\Pages\ListNewsletterCampaigns;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterList;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Hírlevél: a Mailster-kampányok és eredményeik, csak megtekintésre (a szerkesztés a Mailsterben marad). */
class NewsletterCampaignResource extends Resource
{
    protected static ?string $model = NewsletterCampaign::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static string|UnitEnum|null $navigationGroup = 'Hírlevél';

    protected static ?string $modelLabel = 'kampány';

    protected static ?string $pluralModelLabel = 'hírlevél-kampányok';

    protected static ?string $navigationLabel = 'Kampányok';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $listNames = fn () => NewsletterList::pluck('name', 'mailster_id')->all();

        return $table
            ->defaultSort('finished_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Kampány')->searchable()->wrap()
                    ->description(fn (NewsletterCampaign $record) => $record->subject),
                TextColumn::make('status')->label('Állapot')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'finished' => 'Kiküldve',
                        'active' => 'Küldés alatt',
                        'queued' => 'Időzítve',
                        'paused' => 'Szüneteltetve',
                        'draft' => 'Vázlat',
                        'autoresponder' => 'Automatikus',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'finished' => 'success',
                        'active', 'queued' => 'info',
                        'paused' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('lists')->label('Listák')
                    ->formatStateUsing(fn ($state) => collect((array) $state)->map(fn ($id) => $listNames()[$id] ?? "#{$id}")->implode(', '))
                    ->placeholder('–')->wrap()->toggleable(),
                TextColumn::make('finished_at')->label('Kiküldve')->dateTime('Y.m.d. H:i')->sortable()->placeholder('–'),
                TextColumn::make('sent')->label('Elküldve')->numeric(locale: 'hu')->alignEnd()->placeholder('–'),
                TextColumn::make('opens')->label('Megnyitás')->alignEnd()->placeholder('–')
                    ->formatStateUsing(fn ($state, NewsletterCampaign $record) => $state.($record->openRate() !== null ? ' ('.$record->openRate().'%)' : '')),
                TextColumn::make('clicks')->label('Kattintás')->alignEnd()->placeholder('–')
                    ->formatStateUsing(fn ($state, NewsletterCampaign $record) => $state.($record->clickRate() !== null ? ' ('.$record->clickRate().'%)' : '')),
                TextColumn::make('unsubscribes')->label('Leiratkozás')->alignEnd()->placeholder('–')->toggleable(),
                TextColumn::make('source_site')->label('Oldal')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Állapot')->options([
                    'finished' => 'Kiküldve', 'active' => 'Küldés alatt', 'queued' => 'Időzítve',
                    'paused' => 'Szüneteltetve', 'draft' => 'Vázlat', 'autoresponder' => 'Automatikus',
                ]),
                SelectFilter::make('source_site')->label('Oldal')->options(fn () => array_combine(array_keys(config('hid.sites')), array_keys(config('hid.sites')))),
            ])
            ->recordActions([
                Action::make('megnyitas')->label('Megnézem')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (NewsletterCampaign $record) => $record->url, shouldOpenInNewTab: true)
                    ->visible(fn (NewsletterCampaign $record) => filled($record->url)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListNewsletterCampaigns::route('/')];
    }
}
