<?php

namespace App\Filament\Resources\Tasks;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Filament\Resources\Tasks\Pages\EditTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\Registration;
use App\Models\Task;
use App\Models\TeamEvent;
use App\Models\Tour;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use App\Support\RowTone;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'Túrák';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'teendő';

    protected static ?string $pluralModelLabel = 'teendők';

    public static function getNavigationBadge(): ?string
    {
        $count = Task::query()->open()->whereDate('due_date', '<=', today())->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function formComponents(bool $withSubject = true): array
    {
        return array_values(array_filter([
            TextInput::make('title')->label('Teendő')->required()->columnSpanFull(),
            DatePicker::make('due_date')->label('Határidő'),
            Select::make('assigned_user_id')->label('Felelős')
                ->relationship('assignee', 'name', fn (Builder $query) => $query->where('active', true))
                ->searchable()
                ->preload(),
            Select::make('status')->label('Állapot')->options(TaskStatus::class)->default(TaskStatus::Nyitott)->required(),
            $withSubject ? MorphToSelect::make('taskable')->label('Mihez tartozik')
                ->types([
                    MorphToSelect\Type::make(Tour::class)->titleAttribute('name')->label('Túra')
                        ->getOptionLabelFromRecordUsing(fn (Tour $record) => $record->displayName()),
                    MorphToSelect\Type::make(Registration::class)->titleAttribute('id')->label('Jelentkezés')
                        ->getOptionLabelFromRecordUsing(fn (Registration $record) => $record->person?->full_name.' – '.$record->tour?->name),
                    MorphToSelect\Type::make(TeamEvent::class)->titleAttribute('client_name')->label('Csapatépítő'),
                ])
                ->searchable()
                ->columnSpanFull() : null,
            Textarea::make('notes')->label('Megjegyzés')->columnSpanFull(),
        ]));
    }

    public static function tableColumns(bool $withSubject = true): array
    {
        return array_values(array_filter([
            TextColumn::make('title')->label('Teendő')->searchable()->wrap(),
            $withSubject ? TextColumn::make('taskable_type')->label('Mihez')
                ->state(fn (Task $record) => $record->subjectLabel())
                ->placeholder('általános')
                ->wrap() : null,
            TextColumn::make('due_date')->label('Határidő')->date('Y.m.d.')->sortable()
                ->color(fn (Task $record) => $record->status === TaskStatus::Nyitott && $record->due_date?->isPast() ? 'danger' : null),
            TextColumn::make('assignee.name')->label('Felelős')->placeholder('–'),
            TextColumn::make('status')->label('Állapot')->badge(),
        ]));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components(static::formComponents());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['taskable', 'assignee']))
            ->recordClasses(fn (Task $record) => RowTone::task($record))
            ->defaultSort('due_date')
            ->columns(static::tableColumns())
            ->filters([
                SelectFilter::make('status')->label('Állapot')->options(TaskStatus::class)->default(TaskStatus::Nyitott->value),
                SelectFilter::make('assigned_user_id')->label('Felelős')
                    ->relationship('assignee', 'name', fn (Builder $query) => $query->where('role', UserRole::Iroda)),
                SelectFilter::make('taskable_type')->label('Típus')
                    ->options(['tour' => 'Túra', 'registration' => 'Jelentkezés', 'team_event' => 'Csapatépítő']),
                Filter::make('lejart')->label('Lejárt határidő')
                    ->query(fn (Builder $query) => $query->whereDate('due_date', '<', today())),
                Filter::make('enyem')->label('Csak az enyém')
                    ->query(fn (Builder $query) => $query->where('assigned_user_id', auth()->id())),
            ])
            ->recordActions([
                Action::make('kesz')
                    ->label('Kész')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (Task $record) => $record->status === TaskStatus::Nyitott)
                    ->action(fn (Task $record) => $record->update(['status' => TaskStatus::Kesz])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }
}
