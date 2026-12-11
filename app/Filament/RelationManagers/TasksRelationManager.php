<?php

namespace App\Filament\RelationManagers;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/** Teendők egy túrán, jelentkezésen vagy csapatépítőn. */
class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Teendők';

    public function form(Schema $schema): Schema
    {
        return $schema->components(TaskResource::formComponents(withSubject: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_date')
            ->columns(TaskResource::tableColumns(withSubject: false))
            ->headerActions([
                CreateAction::make()->label('Új teendő'),
            ])
            ->recordActions([
                Action::make('kesz')
                    ->label('Kész')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (Task $record) => $record->status === TaskStatus::Nyitott)
                    ->action(fn (Task $record) => $record->update(['status' => TaskStatus::Kesz])),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
