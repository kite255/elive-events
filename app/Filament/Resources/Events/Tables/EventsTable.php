<?php

namespace App\Filament\Resources\Events\Tables;

use App\Services\EventPresetService;

use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class EventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->heading(fn (): string => 'All events (' . \App\Filament\Resources\Events\EventResource::getEloquentQuery()->count() . ')')
            ->searchable(['organization.name'])
            ->columns([
                TextColumn::make('name')
                    ->label('Event / Organization')
                    ->searchable(['name', 'event_code'])
                    ->sortable()
                    ->weight('medium')
                    ->wrap()
                    ->extraAttributes(['class' => 'elive-event-name-cell'])
                    ->description(
                        fn ($record): ?string =>
                            $record->organization?->name
                    ),

                TextColumn::make('event_code')
                    ->label('Event code')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('organization.name')
                    ->label('Organization')
                    ->wrap()
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('event_type')
                    ->label('Type')
                    ->badge()
                    ->color('info')
                    ->wrap()
                    ->formatStateUsing(
                        fn (?string $state, $record): string =>
                            EventPresetService::eventTypeLabel(
                                $state,
                                $record->custom_event_type
                            )
                    )
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('schedule_mode')
                    ->label('Structure')
                    ->badge()
                    ->formatStateUsing(
                        fn (?string $state): string =>
                            $state === 'multi_day'
                                ? 'Multi-day'
                                : 'Single-day'
                    )
                    ->color(
                        fn (?string $state): string =>
                            $state === 'multi_day'
                                ? 'info'
                                : 'gray'
                    )
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('days_count')
                    ->label('Days')
                    ->counts('days')
                    ->numeric()
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('sessions_count')
                    ->label('Sessions')
                    ->counts('sessions')
                    ->numeric()
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('attendees_count')
                    ->label('Registered')
                    ->counts('attendees')
                    ->numeric()
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('capacity')
                    ->label('Capacity')
                    ->formatStateUsing(
                        fn ($state): string =>
                            filled($state)
                                ? number_format((int) $state)
                                : 'Unlimited'
                    )
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('starts_at')
                    ->label('Event date')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (?string $state): string =>
                            match ($state) {
                                'draft' => 'Draft',
                                'active' => 'Active',
                                'completed' => 'Completed',
                                'cancelled' => 'Cancelled',
                                default =>
                                    $state
                                        ? ucfirst(
                                            str_replace(
                                                '_',
                                                ' ',
                                                $state
                                            )
                                        )
                                        : '-',
                            }
                    )
                    ->colors([
                        'gray' => 'draft',
                        'success' => 'active',
                        'info' => 'completed',
                        'danger' => 'cancelled',
                    ])
                    ->sortable(),

                TextColumn::make('venue')
                    ->label('Venue')
                    ->searchable()
                    ->toggleable(
                        isToggledHiddenByDefault: true
                    ),

                TextColumn::make('ends_at')
                    ->label('Ends')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(
                        isToggledHiddenByDefault: true
                    ),

                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable()
                    ->toggleable(
                        isToggledHiddenByDefault: true
                    ),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(
                        isToggledHiddenByDefault: true
                    ),

                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(
                        isToggledHiddenByDefault: true
                    ),
            ])
            ->filters([
                SelectFilter::make('organization')
                    ->relationship(
                        'organization',
                        'name'
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('event_type')
                    ->label('Event Type')
                    ->options(
                        EventPresetService::eventTypes()
                    ),

                SelectFilter::make('schedule_mode')
                    ->label('Schedule')
                    ->options([
                        'single_day' =>
                            'Single-day Event',
                        'multi_day' =>
                            'Multi-day Event',
                    ]),

                SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'active' => 'Active',
                        'completed' => 'Completed',
                        'cancelled' => 'Cancelled',
                    ]),

                TernaryFilter::make(
                    'registration_is_open'
                )
                    ->label('Public Registration')
                    ->trueLabel('Registration Open')
                    ->falseLabel('Registration Closed')
                    ->placeholder('All Events'),

                TernaryFilter::make('sessions_enabled')
                    ->label('Sessions')
                    ->trueLabel('Sessions Enabled')
                    ->falseLabel('Sessions Disabled')
                    ->placeholder('All Events'),
            ])
            ->recordActions([
                \Filament\Actions\Action::make('workspace')
                    ->label('Open')
                    ->color('info')
                    ->icon('heroicon-o-arrow-right')
                    ->visible(fn ($record): bool => auth()->user() instanceof \App\Models\User
                        && \App\Filament\Resources\Events\Pages\EventWorkspace::authorizedEvents(auth()->user())->whereKey($record->getKey())->exists())
                    ->url(fn ($record): string => \App\Filament\Resources\Events\EventResource::getUrl('workspace', ['record' => $record->getKey()])),
                ActionGroup::make([
                    EditAction::make()->label('Edit'),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('More actions'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->searchPlaceholder('Search events')
            ->defaultSort('starts_at', 'desc');
    }
}
