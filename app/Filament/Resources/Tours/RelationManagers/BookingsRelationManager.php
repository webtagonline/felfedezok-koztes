<?php

namespace App\Filament\Resources\Tours\RelationManagers;

use App\Enums\BookingStatus;
use App\Enums\Currency;
use App\Models\TourBooking;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Szállásfoglalások a túrához – a régi „Szállás foglalás” lap helyett. */
class BookingsRelationManager extends RelationManager
{
    protected static string $relationship = 'bookings';

    protected static ?string $title = 'Szállásfoglalások';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('place')->label('Szállás')->required()->columnSpan(2),
            Select::make('status')->label('Állapot')->options(BookingStatus::class)->default(BookingStatus::Tervezett)->required(),
            DatePicker::make('check_in')->label('Érkezés'),
            DatePicker::make('check_out')->label('Távozás')->afterOrEqual('check_in'),
            TextInput::make('booking_ref')->label('Foglalási szám'),
            TextInput::make('price')->label('Ár')->numeric(),
            Select::make('currency')->label('Pénznem')->options(Currency::class)->default(Currency::HUF)->required(),
            TextInput::make('handled_by')->label('Ki intézi')->placeholder('pl. Orsi'),
            Textarea::make('notes')->label('Megjegyzés')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('place')
            ->columns([
                TextColumn::make('place')->label('Szállás')->wrap(),
                TextColumn::make('check_in')->label('Időpont')
                    ->formatStateUsing(fn (TourBooking $record) => $record->check_in
                        ? $record->check_in->format('m.d.').($record->check_out ? '–'.$record->check_out->format('m.d.') : '').($record->nights() ? ' ('.$record->nights().' éj)' : '')
                        : '–'),
                TextColumn::make('booking_ref')->label('Foglalási szám')->placeholder('–')->copyable(),
                TextColumn::make('price')->label('Ár')
                    ->formatStateUsing(fn (TourBooking $record) => $record->price !== null
                        ? number_format((float) $record->price, $record->currency === Currency::HUF ? 0 : 2, ',', ' ').' '.($record->currency?->symbol() ?? 'Ft')
                        : '–'),
                TextColumn::make('status')->label('Állapot')->badge(),
                TextColumn::make('handled_by')->label('Intézi')->placeholder('–'),
                TextColumn::make('ledger_entry_id')->label('Kiadásban')
                    ->formatStateUsing(fn ($state) => $state ? 'rögzítve' : null)
                    ->placeholder('–'),
            ])
            ->headerActions([CreateAction::make()->label('Új foglalás')])
            ->recordActions([
                Action::make('kiadas')
                    ->label('Kiadásba')
                    ->icon('heroicon-o-banknotes')
                    ->visible(fn (TourBooking $record) => ! $record->ledger_entry_id && $record->price !== null && $record->status !== BookingStatus::Lemondva)
                    ->requiresConfirmation()
                    ->modalDescription('A foglalás ára szállásdíjként a túra kiadásai közé kerül.')
                    ->action(function (TourBooking $record) {
                        $record->recordAsExpense();
                        Notification::make()->title('Kiadásként rögzítve')->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
