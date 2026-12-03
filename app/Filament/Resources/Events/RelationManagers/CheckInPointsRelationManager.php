<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

use Illuminate\Database\Eloquent\Model;

class CheckInPointsRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && $ownerRecord->canBeManagedBy(auth()->user())
            && ($ownerRecord->registration_is_open
                || $ownerRecord->registration_auto_generate_badge
                || $ownerRecord->allowsSessionCheckIn()
                || $ownerRecord->ticketSetting?->ticket_sales_enabled
                || $ownerRecord->ticketTypes()->exists()
                || $ownerRecord->ticketOrders()->exists()
                || $ownerRecord->attendees()->exists()
                || $ownerRecord->checkInPoints()->exists()
                || $ownerRecord->checkIns()->exists());
    }

    protected static string $relationship = 'checkInPoints';

    protected static ?string $title = 'Check-in Points';

    protected static ?string $modelLabel = 'Check-in Point';

    protected static ?string $pluralModelLabel = 'Check-in Points';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Grid::make(1)
                    ->schema([
                        TextInput::make('name')
                            ->label('Point Name')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Main Gate, VIP Entrance, Registration Desk'),

                        TextInput::make('location')
                            ->label('Location')
                            ->maxLength(255)
                            ->placeholder('Main hall entrance, left side gate'),
                    ]),

                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('')
            ->paginated(fn (): bool => $this->getOwnerRecord()->checkInPoints()->count() > 10)
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder('Search check-in points')
            ->emptyStateHeading('No check-in points')
            ->emptyStateDescription('Add check-in points for your event.')
            ->emptyStateIcon('heroicon-o-map-pin')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Point Name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->extraAttributes(['class' => 'elive-configuration-cell']),

                TextColumn::make('location')
                    ->label('Location')
                    ->searchable()
                    ->placeholder('No location'),

                TextColumn::make('check_ins_count')
                    ->label('Check-ins')
                    ->counts('checkIns')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->toolbarActions([
                CreateAction::make()
                    ->extraAttributes(['class' => 'elive-configuration-add'])
                    ->modalWidth('lg')
                    ->createAnother(false)
                    ->modalSubmitActionLabel('Create Check-in Point')
                    ->label('Add Check-in Point')->color('info')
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
                EditAction::make()->color('info')
                    ->modalWidth('lg'),
                DeleteAction::make(),
                ])->color('gray')->icon('heroicon-m-ellipsis-vertical')->tooltip('More actions'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}