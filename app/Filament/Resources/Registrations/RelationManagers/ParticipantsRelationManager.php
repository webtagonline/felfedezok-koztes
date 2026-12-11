<?php

namespace App\Filament\Resources\Registrations\RelationManagers;

use App\Models\Participant;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** A jelentkezés résztvevői (helyenként egy adatlap). */
class ParticipantsRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Résztvevők és adatlapok';

    public static function formComponents(): array
    {
        return [
            Section::make('Résztvevő')->columns(3)->schema([
                TextInput::make('name')->label('Név')->required(),
                TextInput::make('email')->label('E-mail')->email(),
                TextInput::make('phone')->label('Telefon'),
                Select::make('age_group')->label('Korcsoport')
                    ->options(['6-14' => '6–14', '15-18' => '15–18', '19-60' => '19–60', '61+' => '61+']),
                Select::make('weight_band')->label('Súly')
                    ->options(['25-50' => '25–50 kg', '51-75' => '51–75 kg', '76-90' => '76–90 kg', '91-110' => '91–110 kg', '110+' => '110 kg felett']),
                TextInput::make('height_cm')->label('Magasság')->numeric()->suffix('cm'),
                Select::make('boat')->label('Hajó')->options(['egyes' => 'Egyes', 'paros' => 'Páros']),
                Select::make('experience')->label('Tapasztalat')
                    ->options(['kezdo' => 'Kezdő', 'alkalmi' => 'Alkalmi', 'rendszeres' => 'Rendszeres', 'tenger' => 'Tengeri tapasztalattal']),
                Select::make('role')->label('Szerep')->options(['kajakos' => 'Kajakos', 'kisero' => 'Kísérő'])->default('kajakos'),
                Toggle::make('can_swim')->label('Tud úszni')->inline(false),
                Toggle::make('kayaked_before')->label('Kajakozott már')->inline(false),
                Toggle::make('own_boat')->label('Saját hajóval jön')->inline(false),
            ]),
            Section::make('Vészhelyzet és egészség')->columns(2)->schema([
                TextInput::make('emergency_name')->label('Értesítendő személy'),
                TextInput::make('emergency_phone')->label('Vészhelyzeti telefon'),
                Textarea::make('health_note')->label('Egészségügyi megjegyzés')
                    ->helperText('Titkosítva tárolódik; a ChatGPT nem kapja meg.')
                    ->columnSpanFull(),
                Toggle::make('medical_consent')->label('Hozzájárult az orvosi segítség hívásához'),
                CheckboxList::make('declarations')->label('Elfogadott nyilatkozatok')
                    ->options([
                        'biztonsag' => 'Biztonsági nyilatkozat',
                        'aszf' => 'ÁSZF és adatkezelés',
                        'felelosseg' => 'Felelősségvállalás',
                        'foto' => 'Fotók megosztása',
                    ]),
                TextInput::make('referral')->label('Honnan hallott rólunk'),
                Toggle::make('form_completed')->label('Adatlap kitöltve'),
            ]),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Név')->placeholder('nincs megadva'),
                TextColumn::make('phone')->label('Telefon')->placeholder('–'),
                TextColumn::make('age_group')->label('Kor')->placeholder('–'),
                TextColumn::make('boat')->label('Hajó')->placeholder('–'),
                IconColumn::make('own_boat')->label('Saját hajó')->boolean(),
                IconColumn::make('form_completed')->label('Adatlap')->boolean(),
                IconColumn::make('attended')->label('Megjelent')->boolean()->placeholder('–'),
            ])
            ->headerActions([CreateAction::make()->label('Új résztvevő')])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
