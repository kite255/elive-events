<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

use Illuminate\Database\Eloquent\Model;

class BadgeTypesRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && $ownerRecord->canBeManagedBy(auth()->user())
            && ((bool) $ownerRecord->registration_auto_generate_badge || $ownerRecord->badgeTypes()->exists() || $ownerRecord->badgeTemplates()->exists() || $ownerRecord->attendees()->whereNotNull('badge_path')->exists());
    }

    protected static string $relationship = 'badgeTypes';

    protected static ?string $title = 'Badge Types';

    protected static ?string $modelLabel = 'Badge Type';

    protected static ?string $pluralModelLabel = 'Badge Types';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                TextInput::make('name')
                    ->label('Badge Type Name')
                    ->placeholder('e.g. VIP, Delegate, Staff')
                    ->extraFieldWrapperAttributes(['class' => 'elive-badge-type-name'])
                    ->helperText('Configure badge artwork in Badge Templates.')
                    ->columnSpanFull()
                    ->required()
                    ->maxLength(255)
                    ->rule(fn (?\App\Models\BadgeType $record) => \Illuminate\Validation\Rule::unique('badge_types', 'name')->where('event_id', $this->getOwnerRecord()->id)->ignore($record?->getKey())),

                Toggle::make('is_default')
                    ->label('Default Badge Type')
                    ->helperText('Automatically assigned when no badge type is specified.')
                    ->onColor('info')
                    ->inline(false)
                    ->default(false),

                Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Available for attendee assignment.')
                    ->onColor('info')
                    ->inline(false)
                    ->default(true),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('')
            ->emptyStateHeading('No badge types')
            ->emptyStateDescription('Add badge types for your participants.')
            ->emptyStateIcon('heroicon-o-identification')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Badge Type')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->extraAttributes(['class' => 'elive-badge-type-cell']),

                TextColumn::make('is_default')
                    ->label('Default')
                    ->state(fn ($record): string => $record->is_default ? 'Yes' : '—'),

                TextColumn::make('is_active')
                    ->label('Status')
                    ->state(fn ($record): string => $record->is_active ? 'Active' : 'Inactive')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Active' ? 'success' : 'gray'),

                TextColumn::make('attendees_count')
                    ->label('Attendees')
                    ->counts('attendees')
                    ->sortable(),
            ])
            ->toolbarActions([
                CreateAction::make()
                    ->label('Add Badge Type')->color('info')
                    ->icon('heroicon-o-plus')
                    ->extraAttributes(['class' => 'elive-add-badge-type'])
                    ->modalWidth('lg')
                    ->modalSubmitActionLabel('Create Badge Type')
                    ->createAnother(false)
                    ->mutateDataUsing(function (array $data): array {
                        $data['event_id'] = $this->getOwnerRecord()->id;

                        return $data;
                    }),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->color('info')->modalWidth('lg'),
                    DeleteAction::make(),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->extraAttributes(['class' => 'elive-badge-type-actions'])->tooltip('More actions'),
            ])
            ->paginated(fn (): bool => $this->getOwnerRecord()->badgeTypes()->count() > 10)
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder('Search badge types')
            ->defaultSort(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderByDesc('is_default')->orderBy('name'));
    }
}
