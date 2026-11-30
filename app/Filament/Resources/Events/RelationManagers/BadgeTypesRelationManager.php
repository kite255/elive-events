<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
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
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                Grid::make(2)
                    ->schema([
                        TextInput::make('width')->label('Width')->numeric()->minValue(100)->default(600)->required(),
                        TextInput::make('height')->label('Height')->numeric()->minValue(100)->default(900)->required(),
                    ]),

                FileUpload::make('background_path')
                    ->label('Badge Background')
                    ->image()
                    ->disk('public')
                    ->directory('badges/backgrounds')
                    ->maxSize(4096)
                    ->helperText('Existing badge-type background configuration. Use Badge Templates to control generated artwork.'),

                Grid::make(2)
                    ->schema([
                        Toggle::make('is_default')
                            ->label('Default Badge Type')
                            ->default(false),

                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                    ]),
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

                TextColumn::make('size')
                    ->label('Size')
                    ->getStateUsing(fn ($record): string => $record->width.' × '.$record->height.' px'),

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
                    ->mutateDataUsing(function (array $data): array {
                        $data['event_id'] = $this->getOwnerRecord()->id;

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make(),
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
