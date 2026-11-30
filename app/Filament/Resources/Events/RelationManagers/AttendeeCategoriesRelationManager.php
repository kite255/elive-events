<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use App\Services\EventPresetService;
use App\Models\BadgeType;
use Filament\Actions\CreateAction;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

use Illuminate\Database\Eloquent\Model;

class AttendeeCategoriesRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && ($ownerRecord->registration_is_open || $ownerRecord->paymentsAreEnabled()
                || $ownerRecord->attendeeCategories()->exists()
                || EventPresetService::usesRegistration($ownerRecord->event_type)
                || EventPresetService::usesBadges($ownerRecord->event_type));
    }

    protected static string $relationship = 'attendeeCategories';

    protected static ?string $title = 'Participant Types';

    protected static ?string $modelLabel = 'Participant Type';

    protected static ?string $pluralModelLabel = 'Participant Types';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label('Participant Type')
                    ->required()
                    ->maxLength(255)
                    ->rule(fn (?\App\Models\AttendeeCategory $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                        $exists = $this->getOwnerRecord()->attendeeCategories()
                            ->where('name', $value)
                            ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                            ->exists();

                        if ($exists) {
                            \Filament\Notifications\Notification::make()
                                ->title('Participant type already exists')
                                ->body('This name is already used in this event. Enter a different name or edit the existing participant type.')
                                ->warning()
                                ->send();

                            $fail('A participant type with this name already exists in this event.');
                        }
                    })
                    ->placeholder('e.g. Delegate, Speaker, Invited VIP')
                    ->columnSpanFull()
                    ->extraFieldWrapperAttributes(['class' => 'elive-participant-type-field']),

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
                        'Optional administrative grouping.'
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
                    ->rule(fn () => \Illuminate\Validation\Rule::exists('badge_types', 'id')->where('event_id', $this->getOwnerRecord()->id))
                    ->helperText(
                        'Automatically assigned to this participant type.'
                    ),

                TextInput::make('registration_fee_override')
                    ->label('Registration Fee Override')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999999999.99)
                    ->step(0.01)
                    ->nullable()
                    ->rules(['decimal:0,2'])
                    ->prefix(fn (): string => $this->getOwnerRecord()->paymentCurrency())
                    ->helperText(fn (): string => config('registration.category_pricing_enabled') && $this->getOwnerRecord()->paymentSetting?->registration_pricing_mode === 'category'
                        ? 'Blank = default fee; 0 = free.'
                        : 'Saved for future category pricing; currently inactive.')
                    ->visible(fn (?\App\Models\AttendeeCategory $record): bool => $this->getOwnerRecord()->paymentsAreEnabled() && ((config('registration.category_pricing_enabled') && $this->getOwnerRecord()->paymentSetting?->registration_pricing_mode === 'category') || $record?->registration_fee_override !== null)),

                ColorPicker::make('color')
                    ->label('Category Color'),

                Toggle::make('is_public')
                    ->label('Public Registration')
                    ->onColor('info')
                    ->default(true)
                    ->helperText(
                        'Allow participants to select this type.'
                    ),

                Toggle::make('is_active')
                    ->label('Active')
                    ->onColor('info')
                    ->default(true)
                    ->helperText(
                        'Inactive types cannot be selected.'
                    ),

                TextInput::make('sort_order')
                    ->label('Display Order')
                    ->numeric()
                    ->default(0)
                    ->minValue(0),

                Textarea::make('description')
                    ->label('Description')
                    ->rows(2)
                    ->maxLength(1000)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('')
            ->paginated(fn (): bool => $this->getOwnerRecord()->attendeeCategories()->count() > 10)
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder('Search participant types')
            ->emptyStateHeading('No participant types')
            ->emptyStateDescription('Add participant types to organize event attendees.')
            ->emptyStateIcon('heroicon-o-user-group')
            ->recordTitleAttribute('name')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label('Participant Type')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->extraAttributes(['class' => 'elive-configuration-cell'])
                    ->description(fn ($record): string => $record->group_name ?: 'General Participants'),

                TextColumn::make('group_name')
                    ->label('Group')
                    ->placeholder('General Participants')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('badgeType.name')
                    ->label('Default Badge')
                    ->placeholder('Not assigned')
                    ->sortable(),

                TextColumn::make('registration_fee_override')
                    ->label(fn (): string => config('registration.category_pricing_enabled') && $this->getOwnerRecord()->paymentSetting?->registration_pricing_mode === 'category' ? 'Registration Fee' : 'Inactive fee override')
                    ->formatStateUsing(fn ($state): string => (float) $state === 0.0
                        ? 'Complimentary'
                        : $this->getOwnerRecord()->paymentCurrency().' '.number_format((float) $state, (float) $state === floor((float) $state) ? 0 : 2))
                    ->placeholder('Default event fee')
                    ->visible(fn (): bool => $this->getOwnerRecord()->paymentsAreEnabled()),

                TextColumn::make('is_public')
                    ->label('Visibility')
                    ->state(fn ($record): string => $record->is_public ? 'Public' : 'Private'),

                TextColumn::make('is_active')
                    ->label('Status')
                    ->state(fn ($record): string => $record->is_active ? 'Active' : 'Inactive')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Active' ? 'success' : 'gray'),

                TextColumn::make('sort_order')
                    ->label('Order')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->toolbarActions([
                CreateAction::make()
                    ->extraAttributes(['class' => 'elive-configuration-add'])
                    ->modalWidth('3xl')
                    ->createAnother(false)
                    ->modalSubmitActionLabel('Create Participant Type')
                    ->label('Add Participant Type')->color('info')
                    ->icon('heroicon-o-plus'),
            ])
            ->recordActions([
                ActionGroup::make([
                EditAction::make()->color('info')
                    ->modalWidth('3xl'),
                DeleteAction::make(),
                ])->color('gray')->icon('heroicon-m-ellipsis-vertical')->tooltip('More actions'),
            ]);
    }
}