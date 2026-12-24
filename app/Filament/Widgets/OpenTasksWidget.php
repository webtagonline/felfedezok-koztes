<?php

namespace App\Filament\Widgets;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Irányítópult: a következő hét nyitott és a lejárt teendői. */
class OpenTasksWidget extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Teendők a következő 7 napban és lejártak')
            ->query(fn () => Task::query()
                ->open()
                ->with(['taskable', 'assignee'])
                ->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '<=', today()->addDays(7)))
                ->orderByRaw('due_date is null, due_date'))
            ->recordClasses(fn (Task $record) => \App\Support\RowTone::task($record))
            ->columns(TaskResource::tableColumns())
            ->recordActions([
                Action::make('kesz')
                    ->label('Kész')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->action(fn (Task $record) => $record->update(['status' => TaskStatus::Kesz])),
            ])
            ->emptyStateHeading('Nincs nyitott teendő');
    }
}
