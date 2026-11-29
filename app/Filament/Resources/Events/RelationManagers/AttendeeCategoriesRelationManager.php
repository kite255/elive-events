<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use App\Services\EventPresetService;
use App\Models\BadgeType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

use Illuminate\Database\Eloquent\Model;

class AttendeeCategoriesRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && (EventPresetService::usesRegistration($ownerRecord->event_type) || EventPresetService::usesBadges($ownerRecord->event_type));
    }

    protected static string $relationship = 'attendeeCategories';

    protected static ?string $title = 'Participant Types';

    protected static ?string $modelLabel = 'Participant Type';

    protected static ?string $pluralModelLabel = 'Participant Types';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Participant Type')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('e.g. Church Member'),

                Select::make('group_name')
                    ->label('Category Group')
                    ->options([
                        'General Participants' => 'General Participants',
                        'Ministry / Leadership' => 'Ministry / Leadership',
                        'Special Access' => 'Special Access',
                        'Staff / Operations' => 'Staff / Operations',
                    ])
                    ->searchable()
                    ->native(false)
                    ->placeholder('Select group')
                    ->helperText(
                        'Used to organize participant types in the admin area.'
                    ),

                Select::make('badge_type_id')
                    ->label('Default Badge Type')
                    ->options(
                        fn (RelationManager $livewire): array =>
                            BadgeType::query()
                                ->where(
                                    'event_id',
                                    $livewire->getOwnerRecord()->getKey()
                                )
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all()
                    )
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->nullable()
                    ->helperText(
                        'This badge type will be automatically assigned when this participant type is selected.'
                    ),

                TextInput::make('registration_fee_override')
                    ->label('Category registration fee')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999999999.99)
                    ->step(0.01)
                    ->nullable()
                    ->rules(['decimal:0,2'])
                    ->prefix(fn (): string => $this->getOwnerRecord()->paymentCurrency())
                    ->helperText('Leave blank to inherit the event fee; enter 0 for complimentary registration. Saved for future category pricing; fixed pricing remains active.')
                    ->visible(fn (): bool => $this->getOwnerRecord()->paymentsAreEnabled()),

                ColorPicker::make('color')
                    ->label('Category Color'),

                Toggle::make('is_public')
                    ->label('Publicly Selectable')
                    ->default(true)
                    ->helperText(
                        'Allow this participant type to appear on the public registration form.'
                    ),

                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->helperText(
                        'Inactive participant types remain in historical records but cannot be selected.'
                    ),

                TextInput::make('sort_order')
                    ->label('Display Order')
                    ->numeric()
                    ->default(0)
                    ->minValue(0),

                Textarea::make('description')
                    ->label('Description')
                    ->rows(3)
                    ->maxLength(1000)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label('Participant Type')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('group_name')
                    ->label('Group')
                    ->placeholder('General Participants')
                    ->sortable(),

                TextColumn::make('badgeType.name')
                    ->label('Default Badge')
                    ->placeholder('Not assigned')
                    ->sortable(),

                TextColumn::make('registration_fee_override')
                    ->label('Category fee (planned)')
                    ->formatStateUsing(fn ($state): string => (float) $state === 0.0
                        ? 'Complimentary'
                        : $this->getOwnerRecord()->paymentCurrency().' '.number_format((float) $state, 2))
                    ->placeholder('Default event fee')
                    ->visible(fn (): bool => $this->getOwnerRecord()->paymentsAreEnabled()),

                IconColumn::make('is_public')
                    ->label('Public')
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('sort_order')
                    ->label('Order')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add Participant Type'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}