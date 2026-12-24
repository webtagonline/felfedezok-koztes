<?php

namespace App\Filament\Pages;

use App\Support\FormReminder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;
use UnitEnum;

/** Beállítások: az adatlap-emlékeztető e-mail szövege. A küldés módja és a feladó a szerver .env fájljában van. */
class Levelsablonok extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static string|UnitEnum|null $navigationGroup = 'Beállítások';

    protected static ?string $navigationLabel = 'Levélsablonok';

    protected static ?string $title = 'Levélsablonok';

    protected static ?string $slug = 'levelsablonok';

    protected string $view = 'filament.pages.levelsablonok';

    /** @return array{subject: string, body: string, link: string, reply_to: ?string} */
    public function template(): array
    {
        return FormReminder::template();
    }

    public function mailerReady(): bool
    {
        return FormReminder::mailerReady();
    }

    public function sender(): string
    {
        return trim((string) config('mail.from.name').' <'.config('mail.from.address').'>');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('szerkesztes')
                ->label('Szöveg szerkesztése')
                ->icon('heroicon-o-pencil-square')
                ->modalHeading('Adatlap-emlékeztető levél')
                ->modalSubmitActionLabel('Mentés')
                ->fillForm(fn () => FormReminder::template())
                ->schema([
                    TextInput::make('subject')->label('Tárgy')->required()->maxLength(200),
                    Textarea::make('body')->label('A levél szövege')->required()->rows(14)
                        ->helperText('Sima szöveg, a sortörések megmaradnak. Használható jelölők: '
                            .collect(FormReminder::PLACEHOLDERS)->map(fn ($meaning, $key) => "{$key} = {$meaning}")->implode('; ').'.'),
                    TextInput::make('link')->label('Az adatlap kitöltésének oldala')->url()->required()
                        ->helperText('Ez kerül a {link} helyére. A vevő a webshop-fiókjában, a „Túráim” oldalon tölti ki az adatlapot.'),
                    TextInput::make('reply_to')->label('Válaszcím (nem kötelező)')->email()
                        ->helperText('Ha a vevő válaszol a levélre, erre a címre érkezik. Üresen hagyva a feladó címére megy.'),
                ])
                ->action(function (array $data) {
                    FormReminder::saveTemplate($data);
                    Notification::make()->title('A levél szövege elmentve')->success()->send();
                }),
            Action::make('proba')
                ->label('Próbalevél magamnak')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Próbalevél küldése')
                ->modalDescription(fn () => 'A levél mintaadatokkal megy erre a címre: '.auth()->user()->email)
                ->modalSubmitActionLabel('Küldés')
                ->action(function () {
                    try {
                        FormReminder::sendTest(auth()->user()->email, auth()->user()->name);
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title('A próbalevél nem ment el')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    Notification::make()->title('Próbalevél elküldve: '.auth()->user()->email)->success()->send();
                }),
        ];
    }
}
