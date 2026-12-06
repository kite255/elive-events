<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use App\Models\EventDay;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class DaysRelationManager extends RelationManager
{
    protected static string $relationship = 'days';

    protected static ?string $title = 'Event Days';

    protected static ?string $modelLabel = 'Event Day';

    protected static ?string $pluralModelLabel = 'Event Days';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && $ownerRecord->canBeManagedBy(auth()->user())
            && ($ownerRecord->isMultiDay() || $ownerRecord->days()->exists())
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Day name')
                    ->placeholder('e.g. Day 1, Opening Day')
                    ->helperText('Use a short name that attendees and check-in staff can recognize easily.')
                    ->required()
                    ->maxLength(255),

                DatePicker::make('event_date')
                    ->label('Event date')
                    ->helperText('The calendar date for this event day.')
                    ->required()
                    ->native(false),

                TimePicker::make('starts_at')
                    ->label('Start time')
                    ->helperText('Optional. Leave blank if the day has no fixed start time.')
                    ->seconds(false)
                    ->native(false),

                TimePicker::make('ends_at')
                    ->label('End time')
                    ->helperText('Optional. Must be after the start time when provided.')
                    ->seconds(false)
                    ->native(false)
                    ->after('starts_at'),

                TextInput::make('venue_name')
                    ->label('Venue')
                    ->placeholder('e.g. Main Conference Hall')
                    ->helperText('Optional. Leave blank to use the main event venue.')
                    ->maxLength(255),

                TextInput::make('capacity')
                    ->label('Daily capacity')
                    ->placeholder('Unlimited')
                    ->helperText('Optional. Leave blank when this day has no separate capacity limit.')
                    ->numeric()
                    ->minValue(1),

                Select::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                        'completed' => 'Completed',
                        'cancelled' => 'Cancelled',
                    ])
                    ->default('active')
                    ->helperText('Only active days should normally be used for registration and check-in.')
                    ->required()
                    ->native(false),

                Toggle::make('is_registration_open')
                    ->label('Allow registration for this day')
                    ->helperText('When enabled, attendees can select this day on the public registration form.')
                    ->default(true)
                    ->inline(false),

                TextInput::make('display_order')
                    ->label('Display order')
                    ->helperText('Lower numbers appear first on the public registration form.')
                    ->numeric()
                    ->default(0)
                    ->minValue(0),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('')
            ->paginated(fn (): bool => $this->getOwnerRecord()->days()->count() > 10)
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder('Search event days')
            ->emptyStateHeading('No event days')
            ->emptyStateDescription('Add days to organize the event schedule.')
            ->emptyStateIcon('heroicon-o-calendar-days')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('event'))
            ->recordTitleAttribute('name')
            ->defaultSort('event_date')
            ->columns([
                TextColumn::make('name')
                    ->label('Event day')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->extraAttributes(['class' => 'elive-configuration-cell']),

                TextColumn::make('event_date')
                    ->label('Date')
                    ->date('D, d M Y')
                    ->sortable(),

                TextColumn::make('starts_at')
                    ->label('Starts')
                    ->time('H:i')
                    ->placeholder('—'),

                TextColumn::make('ends_at')
                    ->label('Ends')
                    ->time('H:i')
                    ->placeholder('—'),

                TextColumn::make('venue_name')
                    ->getStateUsing(fn (EventDay $record): ?string => $record->effectiveVenue())
                    ->label('Venue')
                    ->searchable()
                    ->placeholder('Not specified')
                    ->toggleable(),

                TextColumn::make('expected_attendees')
                    ->label('Expected')
                    ->getStateUsing(
                        fn (EventDay $record): int => $record
                            ->attendees()
                            ->whereIn('attendees.status', [
                                'registered',
                                'confirmed',
                                'approved',
                                'checked_in',
                            ])
                            ->count()
                    )
                    ->badge(),

                TextColumn::make('pending_attendees')
                    ->label('Pending')
                    ->getStateUsing(
                        fn (EventDay $record): int => $record
                            ->attendees()
                            ->where('attendees.status', 'pending_approval')
                            ->count()
                    )
                    ->badge()
                    ->toggleable(),

                TextColumn::make('capacity')
                    ->label('Capacity')
                    ->numeric()
                    ->placeholder('Unlimited')
                    ->sortable(),

                TextColumn::make('remaining_capacity')
                    ->label('Remaining')
                    ->getStateUsing(function (EventDay $record): string|int {
                        if (
                            blank($record->capacity)
                            || (int) $record->capacity <= 0
                        ) {
                            return 'Unlimited';
                        }

                        $reserved = $record
                            ->attendees()
                            ->whereIn('attendees.status', [
                                'pending_approval',
                                'registered',
                                'confirmed',
                                'approved',
                                'checked_in',
                            ])
                            ->count();

                        return max(
                            0,
                            (int) $record->capacity - $reserved
                        );
                    })
                    ->badge(),

                IconColumn::make('is_registration_open')
                    ->label('Registration')
                    ->boolean()
                    ->trueIcon('heroicon-o-lock-open')
                    ->falseIcon('heroicon-o-lock-closed'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (?string $state): string => match ($state) {
                            'active' => 'Active',
                            'inactive' => 'Inactive',
                            'completed' => 'Completed',
                            'cancelled' => 'Cancelled',
                            default => ucfirst($state ?: 'Unknown'),
                        }
                    )
                    ->sortable(),

                TextColumn::make('display_order')
                    ->label('Order')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                        'completed' => 'Completed',
                        'cancelled' => 'Cancelled',
                    ]),

                TernaryFilter::make('is_registration_open')
                    ->label('Registration open')
                    ->trueLabel('Open days')
                    ->falseLabel('Closed days')
                    ->native(false),
            ])
            ->toolbarActions([
                CreateAction::make()
                    ->extraAttributes(['class' => 'elive-configuration-add'])
                    ->modalWidth('xl')
                    ->createAnother(false)
                    ->label('Add Event Day')->color('info')
                    ->icon('heroicon-o-plus')
                    ->modalHeading('Create Event Day')
                    ->modalDescription('Add the date, schedule, venue, registration availability, and capacity for this event day.')
                    ->modalSubmitActionLabel('Create Day')
                    ->mutateDataUsing(function (array $data): array {
                        $data['display_order'] ??= 0;
                        $data['status'] ??= 'active';
                        $data['is_registration_open'] ??= true;

                        return $data;
                    }),

                BulkActionGroup::make([
                    BulkAction::make('activate_selected')
                        ->label('Activate Selected')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Activate selected event days?')
                        ->modalDescription('The selected event days will become active.')
                        ->modalSubmitActionLabel('Activate')
                        ->action(function (Collection $records): void {
                            $records->each(
                                fn (EventDay $record) => $record->update([
                                    'status' => 'active',
                                ])
                            );
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('deactivate_selected')
                        ->label('Deactivate Selected')
                        ->icon('heroicon-o-x-circle')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Deactivate selected event days?')
                        ->modalDescription(
                            'The selected event days will no longer appear as active registration days.'
                        )
                        ->modalSubmitActionLabel('Deactivate')
                        ->action(function (Collection $records): void {
                            $records->each(
                                fn (EventDay $record) => $record->update([
                                    'status' => 'inactive',
                                    'is_registration_open' => false,
                                ])
                            );
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('open_registration_selected')
                        ->label('Open Registration')
                        ->icon('heroicon-o-lock-open')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Open registration for selected days?')
                        ->modalDescription(
                            'Attendees will be able to select these days on the public registration form.'
                        )
                        ->modalSubmitActionLabel('Open Registration')
                        ->action(function (Collection $records): void {
                            $records->each(
                                fn (EventDay $record) => $record->update([
                                    'status' => 'active',
                                    'is_registration_open' => true,
                                ])
                            );
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('close_registration_selected')
                        ->label('Close Registration')
                        ->icon('heroicon-o-lock-closed')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Close registration for selected days?')
                        ->modalDescription(
                            'The selected days will remain in the system, but attendees will not be able to select them.'
                        )
                        ->modalSubmitActionLabel('Close Registration')
                        ->action(function (Collection $records): void {
                            $records->each(
                                fn (EventDay $record) => $record->update([
                                    'is_registration_open' => false,
                                ])
                            );
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make()
                        ->requiresConfirmation(),
                ]),
            ])
            ->recordActions([
                ActionGroup::make([
                EditAction::make()->color('info')
                    ->modalWidth('xl')
                    ->modalHeading('Edit Event Day')
                    ->modalDescription('Update the schedule, venue, capacity, or registration availability for this day.')
                    ->modalSubmitActionLabel('Save Changes'),

                DeleteAction::make()
                    ->requiresConfirmation(),
                ])->color('gray')->icon('heroicon-m-ellipsis-vertical')->tooltip('More actions'),
            ])
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->orderBy('event_date')
                    ->orderBy('display_order')
                    ->orderBy('id')
            );
    }
}
