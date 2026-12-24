<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Operation;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Belépési fiókok: az iroda tagjai és a túravezetők (nem WordPress-fiókok). */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|UnitEnum|null $navigationGroup = 'Beállítások';

    protected static ?string $modelLabel = 'felhasználó';

    protected static ?string $pluralModelLabel = 'felhasználók';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Név')->required(),
            TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true),
            Select::make('role')->label('Szerep')->options(UserRole::class)->required()->default(UserRole::Iroda),
            TextInput::make('phone')->label('Telefon'),
            TextInput::make('password')->label('Jelszó')
                ->password()
                ->revealable()
                ->required(fn (string $operation) => $operation === Operation::Create->value)
                ->dehydrated(fn ($state) => filled($state))
                ->helperText('Szerkesztéskor üresen hagyva a régi jelszó marad.'),
            Toggle::make('active')->label('Aktív')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Név')->searchable(),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('role')->label('Szerep')->badge(),
                IconColumn::make('active')->label('Aktív')->boolean(),
                IconColumn::make('two_factor')->label('Kétlépcsős')
                    ->state(fn (User $record) => $record->hasTwoFactor())
                    ->boolean()
                    ->tooltip(fn (User $record) => $record->hasTwoFactor() ? 'Be van állítva' : (\App\Support\TwoFactor::enabled() ? 'Még nincs beállítva: a következő belépéskor kéri' : 'Nincs beállítva (a kétlépcsős belépés most ki van kapcsolva)')),
                IconColumn::make('chatgpt')->label('ChatGPT')
                    ->state(fn (User $record) => $record->hasChatGptAccess())
                    ->boolean()
                    ->tooltip(fn (User $record) => $record->hasChatGptAccess() ? 'Van élő ChatGPT-kapcsolata' : 'Nincs ChatGPT-kapcsolata'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('ketlepcsos_torles')
                    ->label('Kétlépcsős visszaállítása')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->color('danger')
                    ->visible(fn (User $record) => $record->hasTwoFactor())
                    ->requiresConfirmation()
                    ->modalHeading('Kétlépcsős azonosítás visszaállítása')
                    ->modalDescription('Elveszett vagy cserélt telefon esetén. A felhasználónak a következő belépéskor újra be kell olvasnia a QR-kódot a hitelesítő alkalmazással. A művelet a naplóba kerül.')
                    ->modalSubmitActionLabel('Visszaállítom')
                    ->action(function (User $record) {
                        $record->resetTwoFactor();
                        Notification::make()->title('A kétlépcsős azonosítás visszaállítva')->success()->send();
                    }),
                Action::make('chatgpt_bontas')
                    ->label('ChatGPT-kapcsolat bontása')
                    ->icon('heroicon-o-link-slash')
                    ->color('danger')
                    ->visible(fn (User $record) => $record->hasChatGptAccess())
                    ->requiresConfirmation()
                    ->modalHeading('ChatGPT-kapcsolat bontása')
                    ->modalDescription('A felhasználó ChatGPT-je azonnal elveszíti a hozzáférést a kikötőhöz. Újra csatlakozni a ChatGPT-ben, belépéssel és engedélyezéssel lehet. A művelet a naplóba kerül.')
                    ->modalSubmitActionLabel('Bontom')
                    ->action(function (User $record) {
                        $record->revokeChatGptAccess();
                        Notification::make()->title('A ChatGPT-kapcsolat megszűnt')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
