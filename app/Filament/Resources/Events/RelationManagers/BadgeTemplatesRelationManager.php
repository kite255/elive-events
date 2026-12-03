<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use App\Filament\Resources\BadgeTemplates\BadgeTemplateResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

use Illuminate\Database\Eloquent\Model;

class BadgeTemplatesRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && $ownerRecord->canBeManagedBy(auth()->user())
            && ((bool) $ownerRecord->registration_auto_generate_badge || $ownerRecord->badgeTemplates()->exists() || $ownerRecord->badgeTypes()->exists() || $ownerRecord->attendees()->whereNotNull('badge_path')->exists());
    }

    protected static string $relationship = 'badgeTemplates';

    protected static ?string $title = 'Badge Templates';

    protected static ?string $modelLabel = 'Badge Template';

    protected static ?string $pluralModelLabel = 'Badge Templates';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Template Details')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        Grid::make(2)
                            ->schema([
                                Select::make('category_id')
                                    ->label('Participant Type')
                                    ->relationship('category', 'name', modifyQueryUsing: fn ($query) => $query->where('event_id', $this->getOwnerRecord()->id))
                                    ->rule(fn () => \Illuminate\Validation\Rule::exists('attendee_categories', 'id')->where('event_id', $this->getOwnerRecord()->id))
                                    ->searchable()
                                    ->preload()
                                    ->helperText('Optional. Leave empty for all participant types.'),

                                Select::make('badge_type_id')
                                    ->label('Badge Type')
                                    ->relationship('badgeType', 'name', modifyQueryUsing: fn ($query) => $query->where('event_id', $this->getOwnerRecord()->id))
                                    ->rule(fn () => \Illuminate\Validation\Rule::exists('badge_types', 'id')->where('event_id', $this->getOwnerRecord()->id))
                                    ->searchable()
                                    ->preload()
                                    ->helperText('Optional. Leave empty for all badge types.'),
                            ]),

                        FileUpload::make('background_image_path')
                            ->label('Badge Background')
                            ->image()
                            ->disk('public')
                            ->directory('badge-template-backgrounds')
                            ->visibility('public')
                            ->helperText('Upload a 420x620 badge background image for best result.'),

                        FileUpload::make('logo_path')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('badge-template-logos')
                            ->visibility('public'),
                    ]),

                Section::make('Badge Size')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('width')
                                    ->numeric()
                                    ->default(420)
                                    ->required(),

                                TextInput::make('height')
                                    ->numeric()
                                    ->default(620)
                                    ->required(),
                            ]),
                    ]),

                Section::make('Colors')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                ColorPicker::make('background_color')
                                    ->default('#F8FAFC')
                                    ->required(),

                                ColorPicker::make('header_color')
                                    ->default('#161943')
                                    ->required(),

                                ColorPicker::make('accent_color')
                                    ->default('#F99A12')
                                    ->required(),

                                ColorPicker::make('text_color')
                                    ->default('#0B1F3A')
                                    ->required(),

                                ColorPicker::make('footer_color')
                                    ->default('#0B1F3A')
                                    ->required(),
                            ]),
                    ]),

                Section::make('Visible Fields')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Toggle::make('show_category')
                                    ->default(true),

                                Toggle::make('show_badge_type')
                                    ->default(true),

                                Toggle::make('show_badge_number')
                                    ->default(true),

                                Toggle::make('show_organization')
                                    ->default(true),

                                Toggle::make('show_position')
                                    ->default(true),
                            ]),
                    ]),

                Section::make('Status')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Toggle::make('is_default')
                                    ->label('Default Template')
                                    ->default(false),

                                Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true),
                            ]),
                    ]),
            ]);
    }

    protected function creationFields(): array
    {
        return [
            \Filament\Forms\Components\Radio::make('design_source')
                ->label('How would you like to design the badge?')
                ->options(['upload' => 'Upload Existing Design', 'blank' => 'Design from Scratch'])
                ->descriptions(['upload' => 'Upload artwork in the designer, then add attendee fields.', 'blank' => 'Start with a blank canvas and customize the colors and elements.'])
                ->default('upload')
                ->required()
                ->in(['upload', 'blank'])
                ->live()
                ->columnSpanFull(),
            TextInput::make('name')
                ->label('Template Name')
                ->placeholder('e.g. Conference Delegate Badge')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Select::make('category_id')
                    ->label('Participant Type')
                    ->placeholder('All participant types')
                    ->relationship('category', 'name', modifyQueryUsing: fn ($query) => $query->where('event_id', $this->getOwnerRecord()->id))
                    ->rule(fn () => \Illuminate\Validation\Rule::exists('attendee_categories', 'id')->where('event_id', $this->getOwnerRecord()->id))
                    ->searchable()->preload(),
                Select::make('badge_type_id')
                    ->label('Badge Type')
                    ->placeholder('All badge types')
                    ->relationship('badgeType', 'name', modifyQueryUsing: fn ($query) => $query->where('event_id', $this->getOwnerRecord()->id))
                    ->rule(fn () => \Illuminate\Validation\Rule::exists('badge_types', 'id')->where('event_id', $this->getOwnerRecord()->id))
                    ->searchable()->preload(),
            ])->columnSpanFull(),
            Grid::make(2)->schema([
                TextInput::make('width')->label('Width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(420)->required()->suffix('px'),
                TextInput::make('height')->label('Height')->numeric()->integer()->minValue(100)->maxValue(5000)->default(620)->required()->suffix('px'),
            ])->columnSpanFull(),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Toggle::make('is_default')->label('Default Template')->onColor('info')->default(false),
                Toggle::make('is_active')->label('Active')->onColor('info')->default(true),
            ])->columnSpanFull(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('')
            ->emptyStateHeading('No badge templates')
            ->emptyStateDescription('Create a template to design participant badges.')
            ->emptyStateIcon('heroicon-o-identification')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Template')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->extraAttributes(['class' => 'elive-configuration-cell'])
                    ->description(fn ($record): string => $record->category?->name ?? 'All participant types'),

                TextColumn::make('category.name')
                    ->label('Participant Type')
                    ->badge()
                    ->placeholder('All')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('badgeType.name')
                    ->label('Badge Type')
                    ->badge()
                    ->placeholder('All')
                    ->sortable(),

                TextColumn::make('size')
                    ->label('Size')
                    ->getStateUsing(fn ($record): string => $record->width.' × '.$record->height.' px'),

                IconColumn::make('background_image_path')
                    ->label('Background')
                    ->boolean()
                    ->getStateUsing(fn ($record): bool => filled($record->background_image_path))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('is_default')->label('Default')->state(fn ($record): string => $record->is_default ? 'Yes' : '—'),

                TextColumn::make('is_active')->label('Status')->state(fn ($record): string => $record->is_active ? 'Active' : 'Inactive')->badge()->color(fn (string $state): string => $state === 'Active' ? 'success' : 'gray'),

                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->toolbarActions([
                CreateAction::make()
                    ->label('Add Badge Template')->color('info')
                    ->icon('heroicon-o-plus')
                    ->extraAttributes(['class' => 'elive-configuration-add'])
                    ->modalWidth('xl')
                    ->modalDescription('Choose a starting point, then personalize the badge in the designer.')
                    ->modalSubmitActionLabel('Create & Design')
                    ->createAnother(false)
                    ->schema(fn (): array => $this->creationFields())
                    ->successRedirectUrl(fn ($record): string => BadgeTemplateResource::getUrl('design', ['record' => $record]))
                    ->mutateDataUsing(function (array $data): array {
                        $source = $data['design_source'] ?? 'upload';
                        unset($data['design_source']);
                        $data['event_id'] = $this->getOwnerRecord()->id;
                        $data['design_config'] = ['setup_source' => $source];
                        if ($source === 'blank') {
                            $data['background_color'] = '#161943';
                        }
                        $data += [
                            'background_color' => '#F8FAFC', 'header_color' => '#161943',
                            'accent_color' => '#F99A12', 'text_color' => '#0B1F3A', 'footer_color' => '#0B1F3A',
                            'show_category' => true, 'show_badge_type' => true, 'show_badge_number' => true,
                            'show_organization' => true, 'show_position' => true,
                        ];

                        return $data;
                    })
                    ->after(function ($record): void {
                        $this->createDefaultElements($record);

                        Notification::make()
                            ->title('Badge template created')
                            ->body('Default badge elements have been created.')
                            ->success()
                            ->send();
                    }),
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('design_badge')
                        ->label('Design Badge')
                        ->icon('heroicon-o-pencil-square')
                        ->color('primary')
                        ->url(fn ($record): string => BadgeTemplateResource::getUrl('design', [
                            'record' => $record,
                        ])),

                    Action::make('preview_badge')
                        ->label('Preview Badge')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->url(fn ($record): string => BadgeTemplateResource::getUrl('preview', [
                            'record' => $record,
                        ])),

                    Action::make('create_default_elements')
                        ->label('Reset Default Elements')
                        ->icon('heroicon-o-squares-plus')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Reset badge design elements?')
                        ->modalDescription('This replaces all existing design elements with the default layout. Custom positions and styling will be lost.')
                        ->action(function ($record): void {
                            $this->createDefaultElements($record, true);

                            Notification::make()
                                ->title('Default elements created')
                                ->success()
                                ->send();
                        }),

                    EditAction::make(),

                    DeleteAction::make(),
                ])
                    ->tooltip('More actions')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->color('gray'),
            ])
            ->paginated(fn (): bool => $this->getOwnerRecord()->badgeTemplates()->count() > 10)
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder('Search badge templates')
            ->defaultSort(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderByDesc('is_default')->orderBy('name'));
    }

    protected function createDefaultElements($template, bool $replace = false): void
    {
        if ($replace) {
            $template->elements()->delete();
        }

        if ($template->elements()->exists()) {
            return;
        }

        $elements = [
            [
                'type' => 'text',
                'field_key' => 'event_name',
                'label' => 'Event Name',
                'x' => 40,
                'y' => 55,
                'width' => 340,
                'height' => 30,
                'font_size' => 15,
                'font_weight' => '700',
                'color' => '#FFFFFF',
                'text_align' => 'center',
                'sort_order' => 1,
            ],
            [
                'type' => 'text',
                'field_key' => 'full_name',
                'label' => 'Full Name',
                'x' => 40,
                'y' => 250,
                'width' => 340,
                'height' => 40,
                'font_size' => 28,
                'font_weight' => '800',
                'color' => '#0B1F3A',
                'text_align' => 'center',
                'sort_order' => 2,
            ],
            [
                'type' => 'text',
                'field_key' => 'position',
                'label' => 'Position',
                'x' => 40,
                'y' => 290,
                'width' => 340,
                'height' => 30,
                'font_size' => 15,
                'font_weight' => '500',
                'color' => '#475569',
                'text_align' => 'center',
                'sort_order' => 3,
            ],
            [
                'type' => 'text',
                'field_key' => 'organization_name',
                'label' => 'Organization',
                'x' => 40,
                'y' => 320,
                'width' => 340,
                'height' => 30,
                'font_size' => 14,
                'font_weight' => '500',
                'color' => '#64748B',
                'text_align' => 'center',
                'sort_order' => 4,
            ],
            [
                'type' => 'text',
                'field_key' => 'category',
                'label' => 'Category',
                'x' => 80,
                'y' => 365,
                'width' => 260,
                'height' => 35,
                'font_size' => 22,
                'font_weight' => '800',
                'color' => '#161943',
                'background_color' => '#FFFFFF',
                'text_align' => 'center',
                'sort_order' => 5,
            ],
            [
                'type' => 'text',
                'field_key' => 'badge_type',
                'label' => 'Badge Type',
                'x' => 45,
                'y' => 420,
                'width' => 155,
                'height' => 35,
                'font_size' => 14,
                'font_weight' => '800',
                'color' => '#0F172A',
                'background_color' => '#FFFFFF',
                'text_align' => 'center',
                'sort_order' => 6,
            ],
            [
                'type' => 'text',
                'field_key' => 'badge_number',
                'label' => 'Badge Number',
                'x' => 215,
                'y' => 420,
                'width' => 160,
                'height' => 35,
                'font_size' => 10,
                'font_weight' => '800',
                'color' => '#0F172A',
                'background_color' => '#FFFFFF',
                'text_align' => 'center',
                'sort_order' => 7,
            ],
            [
                'type' => 'qr',
                'field_key' => 'qr_code',
                'label' => 'QR Code',
                'x' => 145,
                'y' => 465,
                'width' => 130,
                'height' => 130,
                'sort_order' => 8,
            ],
        ];

        foreach ($elements as $element) {
            $template->elements()->create($element);
        }
    }
}