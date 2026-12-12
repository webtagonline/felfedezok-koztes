<?php

namespace App\Filament\Resources\Registrations\RelationManagers;

use App\Enums\Currency;
use App\Enums\PaymentGateway;
use App\Enums\PaymentType;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Befizetések a jelentkezésen: előleg, részletek, teljes díj. */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Befizetések';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->label('Típus')->options(PaymentType::class)->required(),
            Select::make('gateway')->label('Fizetési mód')->options(PaymentGateway::class)->required()->default(PaymentGateway::Kezi),
            Select::make('currency')->label('Pénznem')->options(Currency::class)->default(Currency::HUF)->required()->live(),
            TextInput::make('amount')->label('Összeg')->numeric()->suffix('Ft')
                ->required(fn ($get) => static::isHuf($get('currency')))
                ->visible(fn ($get) => static::isHuf($get('currency'))),
            TextInput::make('original_amount')->label('Összeg devizában')->numeric()
                ->required(fn ($get) => ! static::isHuf($get('currency')))
                ->visible(fn ($get) => ! static::isHuf($get('currency'))),
            TextInput::make('exchange_rate')->label('Árfolyam (Ft)')->numeric()
                ->helperText('Üresen hagyva az MNB árfolyama a fizetés napján.')
                ->visible(fn ($get) => ! static::isHuf($get('currency'))),
            DateTimePicker::make('paid_at')->label('Fizetés ideje')->default(now())->seconds(false),
            TextInput::make('woo_order_id')->label('WooCommerce rendelésszám')->numeric(),
            TextInput::make('invoice_number')->label('Számlaszám'),
            TextInput::make('invoice_url')->label('Számla linkje')->url()->columnSpanFull(),
            Textarea::make('note')->label('Megjegyzés')->placeholder('pl. visszautalva, helyszínen fizette')->columnSpanFull(),
        ]);
    }

    protected static function isHuf(mixed $currency): bool
    {
        return ($currency instanceof Currency ? $currency->value : ($currency ?: 'HUF')) === 'HUF';
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('paid_at')
            ->columns([
                TextColumn::make('paid_at')->label('Dátum')->dateTime('Y.m.d. H:i'),
                TextColumn::make('type')->label('Típus')->badge(),
                TextColumn::make('gateway')->label('Mód'),
                TextColumn::make('amount')->label('Összeg')
                    ->formatStateUsing(fn ($state) => Money::huf($state))
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Összesen')->money('HUF', locale: 'hu', decimalPlaces: 0)),
                TextColumn::make('original_amount')->label('Devizában')
                    ->state(fn ($record) => $record->currency && $record->currency !== Currency::HUF
                        ? number_format((float) $record->original_amount, 2, ',', ' ').' '.$record->currency->symbol()
                        : null)
                    ->placeholder('–')
                    ->toggleable(),
                TextColumn::make('woo_order_id')->label('Rendelés')->placeholder('–'),
                TextColumn::make('invoice_number')->label('Számla')->placeholder('–')
                    ->url(fn ($record) => $record->invoice_url, shouldOpenInNewTab: true),
            ])
            ->headerActions([CreateAction::make()->label('Kézi befizetés')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
