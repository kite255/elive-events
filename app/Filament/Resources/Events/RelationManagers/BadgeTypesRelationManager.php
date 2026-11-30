<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

use Illuminate\Database\Eloquent\Model;

class BadgeTypesRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && $ownerRecord->canBeManagedBy(auth()->user())
            && ((bool) $ownerRecord->registration_auto_generate_badge || $ownerRecord->badgeTypes()->exists() || $ownerRecord->badgeTemplates()->exists());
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
                    ->weight('bold'),

                IconColumn::make('is_default')
                    ->label('Default')
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('attendees_count')
                    ->label('Attendees')
                    ->counts('attendees')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add Badge Type')->color('info')
                    ->modalWidth('lg')
                    ->modalSubmitActionLabel('Create Badge Type')
                    ->createAnother(false)
                    ->mutateDataUsing(function (array $data): array {
                        $data['event_id'] = $this->getOwnerRecord()->id;

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('lg'),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
