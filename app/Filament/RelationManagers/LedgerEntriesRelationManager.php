<?php

namespace App\Filament\RelationManagers;

use App\Enums\LedgerBook;
use App\Filament\Resources\LedgerEntries\LedgerEntryResource;
use App\Models\TeamEvent;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/** Kézi bevételek és kiadások egy túrán vagy csapatépítőn. */
class LedgerEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'ledgerEntries';

    protected static ?string $title = 'Bevételek és kiadások';

    public function form(Schema $schema): Schema
    {
        return $schema->components(LedgerEntryResource::formComponents(withOwner: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('entry_date', 'desc')
            ->columns(LedgerEntryResource::tableColumns(withOwner: false))
            ->headerActions([
                CreateAction::make()
                    ->label('Új tétel')
                    ->mutateDataUsing(function (array $data): array {
                        $data['book'] = $this->getOwnerRecord() instanceof TeamEvent
                            ? LedgerBook::Csapatepito->value
                            : LedgerBook::Tura->value;

                        return $data;
                    }),
            ])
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
