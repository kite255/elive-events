<?php

namespace App\Filament\Resources\BadgeTemplates\Pages;

use App\Filament\Resources\BadgeTemplates\BadgeTemplateResource;
use App\Filament\Resources\Events\EventResource;
use App\Models\BadgeTemplate;
use App\Services\BadgeCustomTextConfig;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DesignBadgeTemplate extends Page
{
    protected static string $resource = BadgeTemplateResource::class;

    protected string $view = 'filament.resources.badge-templates.pages.design-badge-template';

    public BadgeTemplate $record;

    public ?array $data = [];

    public function mount(BadgeTemplate $record): void
    {
        abort_unless(BadgeTemplateResource::canEdit($record), 403);
        $this->record = $record;

        $hasSavedDesign = filled(data_get($record->design_config, 'canvas.width')) || filled(data_get($record->design_config, 'elements'));
        $setupSource = data_get($record->design_config, 'setup_source');
        $config = $this->normalizeDesignConfig($record->design_config ?? []);

        $data = [
            'render_mode' => data_get($record->design_config, 'render_mode', ! $hasSavedDesign && in_array($setupSource, ['upload', 'blank'], true) ? 'custom_v1' : 'legacy'),
            'custom_texts' => array_values((array) data_get($config, 'custom_texts', [])),
            'match_artwork_size' => ! $hasSavedDesign && $setupSource === 'upload',
            'print_width_mm' => data_get($config, 'canvas.print_width_mm', 80),
            'print_height_mm' => data_get($config, 'canvas.print_height_mm', 100),
            'background_image_path' => $record->background_image_path,
            'background_color' => $record->background_color ?: '#FFFFFF',
            'photo_enabled' => (bool) data_get($config, 'participant_photo.enabled', false),
            'photo_x' => data_get($config, 'participant_photo.x', 20),
            'photo_y' => data_get($config, 'participant_photo.y', 20),
            'photo_width' => data_get($config, 'participant_photo.width', 80),
            'photo_height' => data_get($config, 'participant_photo.height', 80),
            'photo_shape' => data_get($config, 'participant_photo.shape', 'rectangle'),
            'photo_fit' => data_get($config, 'participant_photo.fit', 'cover'),
            'photo_border_color' => data_get($config, 'participant_photo.border_color', '#FFFFFF'),
            'photo_border_width' => data_get($config, 'participant_photo.border_width', 0),
            'photo_missing' => data_get($config, 'participant_photo.missing', 'placeholder'),
            'logo_path' => $record->logo_path,
            'logo_enabled' => (bool) data_get($config, 'logo.enabled', false),
            'logo_x' => data_get($config, 'logo.x', 20),
            'logo_y' => data_get($config, 'logo.y', 20),
            'logo_width' => data_get($config, 'logo.width', 80),
            'logo_height' => data_get($config, 'logo.height', 80),
            'width' => data_get($config, 'canvas.width', $record->width ?? 420),
            'height' => data_get($config, 'canvas.height', $record->height ?? 620),

            'enabled_elements' => ! $hasSavedDesign
                && in_array($setupSource, ['upload', 'blank'], true)
                && ! array_key_exists('enabled_elements', $config)
                ? ['name', 'category', 'qr_code']
                : $this->resolveEnabledElements($config),

            'name_font_family' => data_get($config, 'name.font_family', 'Bebas Neue'),
            'name_font_weight' => in_array((string) data_get($config, 'name.font_weight'), ['400', '500', '700', '800', '900'], true) ? (string) data_get($config, 'name.font_weight') : '700',
            'name_align' => data_get($config, 'name.align', 'center'),
            'name_uppercase' => (bool) data_get($config, 'name.uppercase', true),
            'name_max_width' => data_get($config, 'name.width', max(100, (int) data_get($config, 'canvas.width', $record->width ?? 420) - 40)),
            'name_min_font_size' => data_get($config, 'name.min_font_size', 8),
            'name_x' => data_get($config, 'name.x', 210),
            'name_y' => data_get($config, 'name.y', 250),
            'name_font_size' => data_get($config, 'name.font_size', 30),
            'name_color' => data_get($config, 'name.color', '#FFFFFF'),

            'category_font_family' => data_get($config, 'category.font_family', 'Bebas Neue'),
            'category_font_weight' => in_array((string) data_get($config, 'category.font_weight'), ['400', '500', '700', '800', '900'], true) ? (string) data_get($config, 'category.font_weight') : '700',
            'category_align' => data_get($config, 'category.align', 'center'),
            'category_uppercase' => (bool) data_get($config, 'category.uppercase', true),
            'category_max_width' => data_get($config, 'category.width', max(100, (int) data_get($config, 'canvas.width', $record->width ?? 420) - 40)),
            'category_min_font_size' => data_get($config, 'category.min_font_size', 8),
            'category_x' => data_get($config, 'category.x', 210),
            'category_y' => data_get($config, 'category.y', 315),
            'category_font_size' => data_get($config, 'category.font_size', 18),
            'category_color' => data_get($config, 'category.color', '#FFFFFF'),
            'category_background' => data_get($config, 'category.background', '#F99A12'),

            'organization_font_family' => data_get($config, 'organization.font_family', 'Bebas Neue'),
            'organization_font_weight' => in_array((string) data_get($config, 'organization.font_weight'), ['400', '500', '700', '800', '900'], true) ? (string) data_get($config, 'organization.font_weight') : '700',
            'organization_align' => data_get($config, 'organization.align', 'center'),
            'organization_uppercase' => (bool) data_get($config, 'organization.uppercase', false),
            'organization_max_width' => data_get($config, 'organization.width', max(100, (int) data_get($config, 'canvas.width', $record->width ?? 420) - 40)),
            'organization_min_font_size' => data_get($config, 'organization.min_font_size', 8),
            'organization_x' => data_get($config, 'organization.x', 210),
            'organization_y' => data_get($config, 'organization.y', 360),
            'organization_font_size' => data_get($config, 'organization.font_size', 14),
            'organization_color' => data_get($config, 'organization.color', '#DBEAFE'),

            'position_font_family' => data_get($config, 'position.font_family', 'Bebas Neue'),
            'position_font_weight' => in_array((string) data_get($config, 'position.font_weight'), ['400', '500', '700', '800', '900'], true) ? (string) data_get($config, 'position.font_weight') : '700',
            'position_align' => data_get($config, 'position.align', 'center'),
            'position_uppercase' => (bool) data_get($config, 'position.uppercase', false),
            'position_max_width' => data_get($config, 'position.width', max(100, (int) data_get($config, 'canvas.width', $record->width ?? 420) - 40)),
            'position_min_font_size' => data_get($config, 'position.min_font_size', 8),
            'position_x' => data_get($config, 'position.x', 210),
            'position_y' => data_get($config, 'position.y', 385),
            'position_font_size' => data_get($config, 'position.font_size', 13),
            'position_color' => data_get($config, 'position.color', '#E0F2FE'),

            'badge_number_font_family' => data_get($config, 'badge_number.font_family', 'Bebas Neue'),
            'badge_number_font_weight' => in_array((string) data_get($config, 'badge_number.font_weight'), ['400', '500', '700', '800', '900'], true) ? (string) data_get($config, 'badge_number.font_weight') : '700',
            'badge_number_align' => data_get($config, 'badge_number.align', 'center'),
            'badge_number_uppercase' => (bool) data_get($config, 'badge_number.uppercase', false),
            'badge_number_max_width' => data_get($config, 'badge_number.width', max(100, (int) data_get($config, 'canvas.width', $record->width ?? 420) - 40)),
            'badge_number_min_font_size' => data_get($config, 'badge_number.min_font_size', 8),
            'badge_number_x' => data_get($config, 'badge_number.x', 210),
            'badge_number_y' => data_get($config, 'badge_number.y', 420),
            'badge_number_font_size' => data_get($config, 'badge_number.font_size', 13),
            'badge_number_color' => data_get($config, 'badge_number.color', '#FFFFFF'),

            'badge_type_font_family' => data_get($config, 'badge_type.font_family', 'Bebas Neue'),
            'badge_type_font_weight' => in_array((string) data_get($config, 'badge_type.font_weight'), ['400', '500', '700', '800', '900'], true) ? (string) data_get($config, 'badge_type.font_weight') : '700',
            'badge_type_align' => data_get($config, 'badge_type.align', 'center'),
            'badge_type_uppercase' => (bool) data_get($config, 'badge_type.uppercase', false),
            'badge_type_max_width' => data_get($config, 'badge_type.width', max(100, (int) data_get($config, 'canvas.width', $record->width ?? 420) - 40)),
            'badge_type_min_font_size' => data_get($config, 'badge_type.min_font_size', 8),
            'badge_type_x' => data_get($config, 'badge_type.x', 210),
            'badge_type_y' => data_get($config, 'badge_type.y', 210),
            'badge_type_font_size' => data_get($config, 'badge_type.font_size', 13),
            'badge_type_color' => data_get($config, 'badge_type.color', '#FFFFFF'),

            'qr_code_x' => data_get($config, 'qr_code.x', 150),
            'qr_code_y' => data_get($config, 'qr_code.y', 465),
            'qr_code_size' => data_get($config, 'qr_code.size', 120),
        ];

        // Unsaved templates use their own canvas, not the historical
        // Camp Meeting defaults. Saved configurations remain authoritative.
        if (! $hasSavedDesign) {
            $data = array_replace($data, $this->proportionalDefaults($data));
        }

        $this->form->fill($data);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([












                Hidden::make('qr_code_x')->default(150),
                Hidden::make('qr_code_y')->default(465),

                Section::make('Canvas Settings')
                    ->description('Artwork and dimensions.')
                    ->collapsible()
                    ->schema([
                        ColorPicker::make('background_color')
                            ->label('Background Color')
                            ->required()
                            ->rule('regex:/^#[0-9a-fA-F]{6}$/')
                            ->live()
                            ->helperText('Used without artwork.'),
                        \Filament\Forms\Components\Toggle::make('match_artwork_size')
                            ->label('Match canvas to uploaded artwork')
                            ->helperText('Resize canvas and elements to match artwork.')
                            ->default(false)->live()->dehydrated(false)->onColor('info'),
                        FileUpload::make('background_image_path')
                            ->label('Upload Badge Artwork')
                            ->disk('public')
                            ->directory(fn (): string => 'badge-template-backgrounds/'.$this->record->getKey())
                            ->preventFilePathTampering(false)
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                $path = $this->normalizeFileUploadPath($value);
                                if ($path && ! $this->isAllowedArtworkPath($path)) {
                                    $fail('Select artwork uploaded for this template.');
                                }
                            })
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->detectArtworkDimensions($state))
                            ->image()
                            ->visibility('public')
                            ->acceptedFileTypes([
                                'image/jpeg',
                                'image/png',
                                'image/webp',
                            ])
                            ->maxSize(5120)
                            ->previewable(true)
                            ->imagePreviewHeight('70')
                            ->downloadable()
                            ->openable()
                            ->preserveFilenames(false)
                            ->helperText(fn ($get): string => 'Match the artwork to the current canvas: '.(int) $get('width').' × '.(int) $get('height').' px.'),

                        Grid::make(2)->schema([
                            TextInput::make('width')
                                ->label('Canvas width')
                                ->numeric()->integer()->minValue(100)->maxValue(5000)->live(onBlur: true)
                                ->default(420)
                                ->required()
                                ->suffix('px'),

                            TextInput::make('height')
                                ->label('Canvas height')
                                ->numeric()->integer()->minValue(100)->maxValue(5000)->live(onBlur: true)
                                ->default(620)
                                ->required()
                                ->suffix('px'),
                        ]),
                    ]),

                Section::make('Element Library')

                    ->schema([
                        CheckboxList::make('enabled_elements')->live()
                            ->hiddenLabel()
                            ->options([
                                'name' => 'Attendee Name',
                                'category' => 'Participant Type',
                                'organization' => 'Organization',
                                'position' => 'Position / Title',
                                'qr_code' => 'QR Code',
                                'badge_number' => 'Badge Number',
                                'badge_type' => 'Badge Type',
                            ])
                            ->columns(2)
                            ->bulkToggleable()
                            ->default(['name', 'category', 'qr_code'])
                            ->helperText('Select an element on the canvas to edit its properties.')
                            ->extraAttributes(['class' => 'elive-element-library']),
                        \Filament\Forms\Components\Toggle::make('logo_enabled')
                            ->label('Logo')
                            ->live()->default(false)->onColor('info')
                            ->visible(fn ($get): bool => $get('render_mode') === 'custom_v1'),
                    ])
                    ->collapsible(),

                Section::make('Advanced Settings')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        \Filament\Forms\Components\Select::make('render_mode')
                            ->label('Rendering mode')
                            ->options(['legacy' => 'Legacy (preserve existing output)', 'custom_v1' => 'Custom (use saved positions)'])
                            ->default('legacy')->required()->in(['legacy', 'custom_v1'])->live()
                            ->helperText('Legacy output remains 80 × 100 mm with fixed rendering positions. Custom mode uses the saved design. Preview before regenerating.'),
                    ]),

                Section::make('Logo Properties')
                    ->collapsible()
                    ->collapsed()
                    ->visible(fn ($get): bool => $get('render_mode') === 'custom_v1')
                    ->schema([
                        FileUpload::make('logo_path')->label('Logo Image')
                            ->disk('public')->directory(fn (): string => 'badge-template-logos/'.$this->record->getKey())
                            ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                            ->maxSize(2048)->visibility('public')->imagePreviewHeight('80')->live()
                            ->preventFilePathTampering()
                            ->required(fn ($get): bool => (bool) $get('logo_enabled')),
                        Grid::make(2)->schema([
                            TextInput::make('logo_x')->label('Left')->numeric()->integer()->minValue(0)->maxValue(5000)->required()->live(onBlur: true)->suffix('px'),
                            TextInput::make('logo_y')->label('Top')->numeric()->integer()->minValue(0)->maxValue(5000)->required()->live(onBlur: true)->suffix('px'),
                            TextInput::make('logo_width')->label('Width')->numeric()->integer()->minValue(1)->maxValue(5000)->required()->live(onBlur: true)->suffix('px'),
                            TextInput::make('logo_height')->label('Height')->numeric()->integer()->minValue(1)->maxValue(5000)->required()->live(onBlur: true)->suffix('px'),
                        ]),
                    ]),

                Section::make('Participant Photo')
                    ->description('Optional photograph from the attendee record. The designer uses a sample placeholder.')
                    ->visible(fn ($get): bool => $get('render_mode') === 'custom_v1')
                    ->collapsible()->collapsed()
                    ->schema([
                        \Filament\Forms\Components\Toggle::make('photo_enabled')->label('Show participant photo')->default(false)->live(),
                        Grid::make(2)->visible(fn ($get): bool => (bool) $get('photo_enabled'))->schema([
                            TextInput::make('photo_x')->label('Left')->numeric()->integer()->minValue(0)->maxValue(5000)->required()->live(onBlur: true)->suffix('px'),
                            TextInput::make('photo_y')->label('Top')->numeric()->integer()->minValue(0)->maxValue(5000)->required()->live(onBlur: true)->suffix('px'),
                            TextInput::make('photo_width')->label('Width')->numeric()->integer()->minValue(1)->maxValue(5000)->required()->live(onBlur: true)->suffix('px')->afterStateUpdated(function ($state, $get, $set): void {
                                if ($get('photo_shape') === 'circle') {
                                    $set('photo_height', $state);
                                }
                            }),
                            TextInput::make('photo_height')->label('Height')->numeric()->integer()->minValue(1)->maxValue(5000)->required()->live(onBlur: true)->suffix('px')->afterStateUpdated(function ($state, $get, $set): void {
                                if ($get('photo_shape') === 'circle') {
                                    $set('photo_width', $state);
                                }
                            }),
                            \Filament\Forms\Components\Select::make('photo_shape')->label('Shape')->options(['rectangle' => 'Rectangle', 'rounded' => 'Rounded rectangle', 'circle' => 'Circle'])->required()->in(['rectangle', 'rounded', 'circle'])->live()
                                ->afterStateUpdated(function ($state, $get, $set): void {
                                    if ($state === 'circle') {
                                        $set('photo_height', $get('photo_width'));
                                    }
                                }),
                            \Filament\Forms\Components\Select::make('photo_fit')->label('Image fit')->options(['cover' => 'Crop to fill', 'contain' => 'Fit inside'])->required()->in(['cover', 'contain'])->live(),
                            ColorPicker::make('photo_border_color')->label('Border colour')->required()->live(),
                            TextInput::make('photo_border_width')->label('Border thickness')->numeric()->integer()->minValue(0)->maxValue(50)->required()->live(onBlur: true)->suffix('px'),
                            \Filament\Forms\Components\Select::make('photo_missing')->label('Missing photo')->options(['placeholder' => 'Show placeholder', 'hidden' => 'Hide photo'])->required()->in(['placeholder', 'hidden'])->live(),
                        ]),
                    ]),

                Section::make('Physical Print Size')
                    ->description('Set the final printed badge dimensions.')
                    ->schema([
                        \Filament\Forms\Components\Select::make('print_size_preset')
                            ->label('Print size preset')
                            ->options([
                                '80x100' => '80 × 100 mm — Portrait',
                                '100x80' => '100 × 80 mm — Landscape',
                                '54x86' => '54 × 86 mm — Portrait',
                                '86x54' => '86 × 54 mm — Landscape',
                                '90x120' => '90 × 120 mm — Portrait',
                                '120x90' => '120 × 90 mm — Landscape',
                            ])
                            ->placeholder('Custom / current dimensions')
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(function ($state, $set): void {
                                if (in_array($state, ['80x100', '100x80', '54x86', '86x54', '90x120', '120x90'], true)) {
                                    [$width, $height] = explode('x', $state);
                                    $set('print_width_mm', (int) $width);
                                    $set('print_height_mm', (int) $height);
                                }
                            }),
                        Grid::make(2)->schema([
                            TextInput::make('print_width_mm')->label('Print width')->numeric()->minValue(20)->maxValue(200)->default(80)->required()->suffix('mm')->live(onBlur: true),
                            TextInput::make('print_height_mm')->label('Print height')->numeric()->minValue(20)->maxValue(200)->default(100)->required()->suffix('mm')->live(onBlur: true),
                        ]),
                    ])
                    ->visible(fn ($get): bool => $get('render_mode') === 'custom_v1')
                    ->collapsible()->collapsed(),

                Section::make('Selected Element Settings')
                    ->description('Select an element on the canvas.')
                    ->schema([])
                    ->extraAttributes([
                        'x-show' => '! selectedKey',
                        'x-cloak' => 'x-cloak',
                    ]),

                Section::make('Attendee Name Properties')
                    ->schema([
                        Grid::make(2)->schema([

                            TextInput::make('name_x')
                                ->label('X position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('name_y')
                                ->label('Y position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('name_font_size')->live(onBlur: true)
                                ->label('Font size')
                                ->numeric()->integer()->minValue(1)->maxValue(500)
                                ->required(),

                            ColorPicker::make('name_color')->live()
                                ->label('Text colour'),
                            \Filament\Forms\Components\Select::make('name_font_family')->live()->label('Font family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->in(['Bebas Neue', 'Creato Display', 'DejaVu Sans']),
                            \Filament\Forms\Components\Select::make('name_font_weight')->live()->label('Font weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->in(['400', '500', '700', '800', '900']),
                            \Filament\Forms\Components\Select::make('name_align')->live()->label('Alignment')->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])->default('center')->required()->in(['left', 'center', 'right']),
                            \Filament\Forms\Components\Toggle::make('name_uppercase')->live()->label('Uppercase text')->default(true),
                            TextInput::make('name_max_width')->live(onBlur: true)->label('Max. width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(360)->required()->suffix('px'),
                            TextInput::make('name_min_font_size')->live(onBlur: true)->label('Min. font size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->suffix('px')->lte('name_font_size'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'name'",
                        'x-cloak' => 'x-cloak',
                    ]),

                Section::make('Participant Type Properties')
                    ->schema([
                        Grid::make(2)->schema([

                            TextInput::make('category_x')
                                ->label('X position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('category_y')
                                ->label('Y position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('category_font_size')->live(onBlur: true)
                                ->label('Font size')
                                ->numeric()->integer()->minValue(1)->maxValue(500)
                                ->required(),

                            ColorPicker::make('category_color')->live()
                                ->label('Text colour'),
                            \Filament\Forms\Components\Select::make('category_font_family')->live()->label('Font family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->in(['Bebas Neue', 'Creato Display', 'DejaVu Sans']),
                            \Filament\Forms\Components\Select::make('category_font_weight')->live()->label('Font weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->in(['400', '500', '700', '800', '900']),
                            \Filament\Forms\Components\Select::make('category_align')->live()->label('Alignment')->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])->default('center')->required()->in(['left', 'center', 'right']),
                            \Filament\Forms\Components\Toggle::make('category_uppercase')->live()->label('Uppercase text')->default(true),
                            TextInput::make('category_max_width')->live(onBlur: true)->label('Max. width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(360)->required()->suffix('px'),
                            TextInput::make('category_min_font_size')->live(onBlur: true)->label('Min. font size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->suffix('px')->lte('category_font_size'),

                            ColorPicker::make('category_background')->live()
                                ->label('Background'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'category'",
                        'x-cloak' => 'x-cloak',
                    ]),

                Section::make('Organization Properties')
                    ->schema([
                        Grid::make(2)->schema([

                            TextInput::make('organization_x')
                                ->label('X position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('organization_y')
                                ->label('Y position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('organization_font_size')->live(onBlur: true)
                                ->label('Font size')
                                ->numeric()->integer()->minValue(1)->maxValue(500)
                                ->required(),

                            ColorPicker::make('organization_color')->live()
                                ->label('Text colour'),
                            \Filament\Forms\Components\Select::make('organization_font_family')->live()->label('Font family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->in(['Bebas Neue', 'Creato Display', 'DejaVu Sans']),
                            \Filament\Forms\Components\Select::make('organization_font_weight')->live()->label('Font weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->in(['400', '500', '700', '800', '900']),
                            \Filament\Forms\Components\Select::make('organization_align')->live()->label('Alignment')->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])->default('center')->required()->in(['left', 'center', 'right']),
                            \Filament\Forms\Components\Toggle::make('organization_uppercase')->live()->label('Uppercase text')->default(false),
                            TextInput::make('organization_max_width')->live(onBlur: true)->label('Max. width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(360)->required()->suffix('px'),
                            TextInput::make('organization_min_font_size')->live(onBlur: true)->label('Min. font size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->suffix('px')->lte('organization_font_size'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'organization'",
                        'x-cloak' => 'x-cloak',
                    ]),

                Section::make('Position / Title Properties')
                    ->schema([
                        Grid::make(2)->schema([

                            TextInput::make('position_x')
                                ->label('X position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('position_y')
                                ->label('Y position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('position_font_size')->live(onBlur: true)
                                ->label('Font size')
                                ->numeric()->integer()->minValue(1)->maxValue(500)
                                ->required(),

                            ColorPicker::make('position_color')->live()
                                ->label('Text colour'),
                            \Filament\Forms\Components\Select::make('position_font_family')->live()->label('Font family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->in(['Bebas Neue', 'Creato Display', 'DejaVu Sans']),
                            \Filament\Forms\Components\Select::make('position_font_weight')->live()->label('Font weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->in(['400', '500', '700', '800', '900']),
                            \Filament\Forms\Components\Select::make('position_align')->live()->label('Alignment')->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])->default('center')->required()->in(['left', 'center', 'right']),
                            \Filament\Forms\Components\Toggle::make('position_uppercase')->live()->label('Uppercase text')->default(false),
                            TextInput::make('position_max_width')->live(onBlur: true)->label('Max. width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(360)->required()->suffix('px'),
                            TextInput::make('position_min_font_size')->live(onBlur: true)->label('Min. font size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->suffix('px')->lte('position_font_size'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'position'",
                        'x-cloak' => 'x-cloak',
                    ]),

                Section::make('Badge Number Properties')
                    ->schema([
                        Grid::make(2)->schema([

                            TextInput::make('badge_number_x')
                                ->label('X position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('badge_number_y')
                                ->label('Y position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('badge_number_font_size')->live(onBlur: true)
                                ->label('Font size')
                                ->numeric()->integer()->minValue(1)->maxValue(500)
                                ->required(),

                            ColorPicker::make('badge_number_color')->live()
                                ->label('Text colour'),
                            \Filament\Forms\Components\Select::make('badge_number_font_family')->live()->label('Font family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->in(['Bebas Neue', 'Creato Display', 'DejaVu Sans']),
                            \Filament\Forms\Components\Select::make('badge_number_font_weight')->live()->label('Font weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->in(['400', '500', '700', '800', '900']),
                            \Filament\Forms\Components\Select::make('badge_number_align')->live()->label('Alignment')->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])->default('center')->required()->in(['left', 'center', 'right']),
                            \Filament\Forms\Components\Toggle::make('badge_number_uppercase')->live()->label('Uppercase text')->default(false),
                            TextInput::make('badge_number_max_width')->live(onBlur: true)->label('Max. width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(360)->required()->suffix('px'),
                            TextInput::make('badge_number_min_font_size')->live(onBlur: true)->label('Min. font size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->suffix('px')->lte('badge_number_font_size'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'badge_number'",
                        'x-cloak' => 'x-cloak',
                    ]),

                Section::make('Badge Type Properties')
                    ->schema([
                        Grid::make(2)->schema([

                            TextInput::make('badge_type_x')
                                ->label('X position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('badge_type_y')
                                ->label('Y position')
                                ->numeric()->integer()
                                ->minValue(0)->maxValue(5000)
                                ->required()->live(onBlur: true)
                                ->suffix('px'),

                            TextInput::make('badge_type_font_size')->live(onBlur: true)
                                ->label('Font size')
                                ->numeric()->integer()->minValue(1)->maxValue(500)
                                ->required(),

                            ColorPicker::make('badge_type_color')->live()
                                ->label('Text colour'),
                            \Filament\Forms\Components\Select::make('badge_type_font_family')->live()->label('Font family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->in(['Bebas Neue', 'Creato Display', 'DejaVu Sans']),
                            \Filament\Forms\Components\Select::make('badge_type_font_weight')->live()->label('Font weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->in(['400', '500', '700', '800', '900']),
                            \Filament\Forms\Components\Select::make('badge_type_align')->live()->label('Alignment')->options(['left' => 'Left', 'center' => 'Center', 'right' => 'Right'])->default('center')->required()->in(['left', 'center', 'right']),
                            \Filament\Forms\Components\Toggle::make('badge_type_uppercase')->live()->label('Uppercase text')->default(false),
                            TextInput::make('badge_type_max_width')->live(onBlur: true)->label('Max. width')->numeric()->integer()->minValue(100)->maxValue(5000)->default(360)->required()->suffix('px'),
                            TextInput::make('badge_type_min_font_size')->live(onBlur: true)->label('Min. font size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->suffix('px')->lte('badge_type_font_size'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'badge_type'",
                        'x-cloak' => 'x-cloak',
                    ]),


                Section::make('Custom text')
                    ->visible(fn ($get): bool => $get('render_mode') === 'custom_v1')
                    ->schema([
                        \Filament\Forms\Components\Repeater::make('custom_texts')
                            ->label('Text elements')
                            ->defaultItems(0)
                            ->maxItems(BadgeCustomTextConfig::MAX_ELEMENTS)
                            ->addActionLabel('Add custom text')
                            ->extraItemActions([
                                Action::make('duplicateCustomText')
                                    ->label('Duplicate text')
                                    ->icon('heroicon-o-document-duplicate')
                                    ->action(function (array $arguments, \Filament\Forms\Components\Repeater $component): void {
                                        abort_unless(BadgeTemplateResource::canEdit($this->record), 403);
                                        $items = $component->getState() ?? [];
                                        if (count($items) >= BadgeCustomTextConfig::MAX_ELEMENTS) {
                                            Notification::make()->title('Custom text limit reached')->body('A badge can contain up to 20 custom text elements.')->warning()->send();

                                            return;
                                        }
                                        $source = $items[$arguments['item'] ?? ''] ?? null;
                                        if (! is_array($source)) {
                                            return;
                                        }
                                        $id = (string) \Illuminate\Support\Str::uuid();
                                        $source['id'] = $id;
                                        $source['x'] = min((int) ($this->data['width'] ?? 420), max(0, (int) ($source['x'] ?? 0) + 12));
                                        $source['y'] = min((int) ($this->data['height'] ?? 620), max(0, (int) ($source['y'] ?? 0) + 12));
                                        $items[$id] = $source;
                                        $component->state($items);
                                        $component->callAfterStateUpdated();
                                    }),
                            ])
                            ->reorderable(false)
                            ->collapsible()
                            ->collapsed()
                            ->itemLabel(fn (array $state): ?string => $state['text'] ?? 'Custom text')
                            ->live()
                            ->schema([
                                Hidden::make('id')->default(fn (): string => (string) \Illuminate\Support\Str::uuid()),
                                TextInput::make('text')->required()->maxLength(BadgeCustomTextConfig::MAX_LENGTH)->live(onBlur: true),
                                Grid::make(2)->schema([
                                    TextInput::make('x')->label('X position')->numeric()->integer()->minValue(0)->maxValue(5000)->default(50)->required()->live(onBlur: true),
                                    TextInput::make('y')->label('Y position')->numeric()->integer()->minValue(0)->maxValue(5000)->default(50)->required()->live(onBlur: true),
                                    TextInput::make('font_size')->numeric()->integer()->minValue(1)->maxValue(500)->default(24)->required()->live(onBlur: true),
                                    TextInput::make('min_font_size')->numeric()->integer()->minValue(1)->maxValue(500)->default(8)->required()->lte('font_size')->live(onBlur: true),
                                    TextInput::make('width')->label('Maximum width')->numeric()->integer()->minValue(1)->maxValue(5000)->default(100)->required()->live(onBlur: true),
                                    ColorPicker::make('color')->default('#FFFFFF')->required()->live(),
                                    \Filament\Forms\Components\Select::make('font_family')->options(['Bebas Neue' => 'Bebas Neue', 'Creato Display' => 'Creato Display', 'DejaVu Sans' => 'DejaVu Sans'])->default('Bebas Neue')->required()->live(),
                                    \Filament\Forms\Components\Select::make('font_weight')->options(['400' => 'Regular', '500' => 'Medium', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'])->default('700')->required()->live(),
                                    \Filament\Forms\Components\Select::make('align')->options(['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'])->default('center')->required()->live(),
                                    \Filament\Forms\Components\Toggle::make('uppercase')->default(false)->live(),
                                ]),
                            ]),
                    ]),

                Section::make('QR Code Settings')
                    ->description('Set QR code size. Drag it on the preview to change position.')
                    ->schema([
                        Grid::make(1)->schema([
                            TextInput::make('qr_code_size')->live(onBlur: true)
                                ->label('Size')
                                ->numeric()
                                ->required()
                                ->suffix('px'),
                        ]),
                    ])
                    ->extraAttributes([
                        'x-show' => "selectedKey === 'qr_code'",
                        'x-cloak' => 'x-cloak',
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview_badge')
                ->label('Preview Badge')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (): string => BadgeTemplateResource::getUrl('preview', [
                    'record' => $this->record,
                ])),

            ActionGroup::make([
                Action::make('add_default_elements')
                    ->label('Add Default Elements')
                    ->icon('heroicon-o-plus-circle')
                    ->action('addDefaultElements'),

                Action::make('reset_design')
                    ->label('Reset Layout')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->modalHeading('Reset badge layout?')
                    ->modalDescription('Reset element positions and sizes. Artwork, colors and print dimensions remain unchanged. Save Design to keep the changes.')
                    ->action('resetDesign'),

                Action::make('back_to_event')
                    ->label('Back to Event')
                    ->icon('heroicon-o-arrow-left')
                    ->visible(fn (): bool => filled($this->record->event_id))
                    ->url(fn (): string => EventResource::getUrl('edit', [
                        'record' => $this->record->event_id,
                    ])),

                Action::make('back')
                    ->label('Back to Templates')
                    ->url(BadgeTemplateResource::getUrl('index')),
            ])
                ->label('More')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button(),

            Action::make('save_design')
                ->label('Save Design')
                ->icon('heroicon-o-check-circle')
                ->color('primary')
                ->action('saveDesign'),
        ];
    }

    protected function proportionalDefaults(array $data): array
    {
        $width = max(100, min(5000, (int) ($data['width'] ?? 420)));
        $height = max(100, min(5000, (int) ($data['height'] ?? 620)));
        $scale = min($width / 420, $height / 620);
        $defaults = [];

        foreach (array_keys($this->elementOptions()) as $key) {
            $element = $this->defaultElement($key);
            $defaults[$key.'_x'] = (int) round($element['x'] * $width / 420);
            $defaults[$key.'_y'] = (int) round($element['y'] * $height / 620);

            if ($key === 'qr_code') {
                $size = max(20, (int) round(120 * $scale));
                $defaults['qr_code_size'] = $size;
                $defaults['qr_code_x'] = max(0, (int) round(($width - $size) / 2));
                $defaults['qr_code_y'] = max(0, min($height - $size, $defaults['qr_code_y']));
                continue;
            }

            $defaults[$key.'_font_size'] = max(1, min(500, (int) round($element['font_size'] * $scale)));
            $defaults[$key.'_min_font_size'] = max(1, (int) round(8 * $scale));
            $defaults[$key.'_max_width'] = max(100, (int) round($width * .86));
        }

        return $defaults;
    }

    public function addDefaultElements(): void
    {
        abort_unless(BadgeTemplateResource::canEdit($this->record), 403);
        $data = $this->data ?? [];
        $enabled = $this->normalizeEnabledElements($data['enabled_elements'] ?? []);
        $defaults = $this->proportionalDefaults($data);

        // Keep positions and styling of elements already enabled.
        foreach ($defaults as $field => $value) {
            foreach ($enabled as $key) {
                if (str_starts_with($field, $key.'_')) {
                    continue 2;
                }
            }
            $data[$field] = $value;
        }
        $data['enabled_elements'] = array_keys($this->elementOptions());
        $this->form->fill($data);

        Notification::make()
            ->title('Default elements added')
            ->body('New elements are sized for the canvas. Existing enabled elements are unchanged. Click Save Design to keep the changes.')
            ->success()
            ->send();
    }

    public function resetDesign(): void
    {
        abort_unless(BadgeTemplateResource::canEdit($this->record), 403);
        $data = $this->data ?? [];
        $this->form->fill(array_replace($data, $this->proportionalDefaults($data), [
            'enabled_elements' => array_keys($this->elementOptions()),
        ]));

        Notification::make()
            ->title('Layout reset')
            ->body('Positions and sizes were reset for the current canvas. Artwork, print dimensions and colors are unchanged. Click Save Design to keep the changes.')
            ->warning()
            ->send();
    }

    public function saveDesign(): void
    {
        abort_unless(BadgeTemplateResource::canEdit($this->record), 403);
        $data = $this->form->getState();

        $backgroundImagePath = $this->normalizeFileUploadPath($data['background_image_path'] ?? null);
        if ($backgroundImagePath && ! $this->isAllowedArtworkPath($backgroundImagePath)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['data.background_image_path' => 'Select artwork uploaded for this template.']);
        }
        $enabledElements = $this->normalizeEnabledElements($data['enabled_elements'] ?? []);

        $previous = $this->record->design_config ?? [];
        $mode = $data['render_mode'] ?? data_get($previous, 'render_mode', 'legacy');
        abort_unless(in_array($mode, ['legacy', 'custom_v1'], true), 422);
        $width = (int) ($data['width'] ?? 420);
        $height = (int) ($data['height'] ?? 620);
        if ($mode === 'custom_v1' && ($width < 100 || $height < 100 || $width > 5000 || $height > 5000 || $width * $height > 16000000)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['data.width' => 'Canvas must be between 100 and 5000 pixels per side and no more than 16 megapixels.']);
        }
        $printSettings = [];
        if ($mode === 'custom_v1') {
            $printSettings = [
                'print_width_mm' => (float) $data['print_width_mm'],
                'print_height_mm' => (float) $data['print_height_mm'],
            ];
        }
        $logoSettings = [];
        $logoAttributes = [];
        if ($mode === 'custom_v1') {
            $logo = $this->logoConfig($data);
            $path = $this->normalizeFileUploadPath($data['logo_path'] ?? null);
            if ($path && $path !== $this->record->logo_path && ! str_starts_with($path, 'badge-template-logos/'.$this->record->getKey().'/')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['data.logo_path' => 'Select a logo uploaded for this template.']);
            }
            if ($logo['enabled'] && (! $path || $logo['x'] + $logo['width'] > $width || $logo['y'] + $logo['height'] > $height)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['data.logo_width' => 'The logo must fit within the canvas and have an image.']);
            }
            $logoSettings = ['logo' => $logo];
            $logoAttributes = ['logo_path' => $path];
        }
        $photoSettings = [];
        if ($mode === 'custom_v1') {
            $photo = $this->photoConfig(array_replace($this->data ?? [], $data));
            if ($photo['enabled']) {
                if ($photo['x'] + $photo['width'] > $width || $photo['y'] + $photo['height'] > $height) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data.photo_width' => 'The participant photo must fit within the canvas.']);
                }
                if ($photo['shape'] === 'circle' && $photo['width'] !== $photo['height']) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data.photo_height' => 'Circular photos must have equal width and height.']);
                }
                if ($photo['border_width'] * 2 >= min($photo['width'], $photo['height'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data.photo_border_width' => 'The border must leave space for the photograph.']);
                }
            }
            $photoSettings = ['participant_photo' => $photo];
        }
        $customTextSettings = [];
        if ($mode === 'custom_v1') {
            try {
                $customTextSettings = ['custom_texts' => BadgeCustomTextConfig::validate(array_values($data['custom_texts'] ?? []), $width, $height)];
            } catch (\Illuminate\Validation\ValidationException $exception) {
                throw \Illuminate\Validation\ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn ($messages, $key) => ['data.'.$key => $messages])->all());
            }
        }
        $fixedConfig = $this->buildFixedConfig($data, $enabledElements);
        $flexibleElements = $this->buildFlexibleElements($data, $enabledElements);

        $this->record->update([
            ...$logoAttributes,
            'background_image_path' => $backgroundImagePath,
            'background_color' => $data['background_color'],
            'width' => (int) ($data['width'] ?? 420),
            'height' => (int) ($data['height'] ?? 620),
            'design_config' => array_merge($previous, $fixedConfig, $logoSettings, $customTextSettings, $photoSettings, [
                'render_mode' => $mode,
                'canvas' => array_merge($previous['canvas'] ?? [], $printSettings, [
                    'width' => (int) ($data['width'] ?? 420),
                    'height' => (int) ($data['height'] ?? 620),
                    'background_image_path' => $backgroundImagePath,
                ]),
                'enabled_elements' => $enabledElements,
                'elements' => $flexibleElements,
            ]),
        ]);

        Notification::make()
            ->title('Badge design saved')
            ->body('The badge design settings were saved successfully.')
            ->success()
            ->send();
    }

    public function getPreviewConfigProperty(): array
    {
        $data = $this->data ?? [];

        $backgroundImagePath = $this->normalizeFileUploadPath(
            $data['background_image_path'] ?? $this->record->background_image_path
        );

        $enabledElements = $this->normalizeEnabledElements(
            $data['enabled_elements'] ?? array_keys($this->elementOptions())
        );

        return array_merge($this->buildFixedConfig($data, $enabledElements), [
            'width' => (int) ($data['width'] ?? 420),
            'height' => (int) ($data['height'] ?? 620),
            'background_image_path' => $backgroundImagePath,
            'background_preview_url' => $this->resolveArtworkPreviewUrl(
                $data['background_image_path'] ?? $this->record->background_image_path
            ),
            'participant_photo' => $this->photoConfig($data),
            'logo' => $this->logoConfig($data),
            'logo_path' => ($path = $this->normalizeFileUploadPath($data['logo_path'] ?? null)) && ($path === $this->record->logo_path || str_starts_with($path, 'badge-template-logos/'.$this->record->getKey().'/')) ? $path : null,
            'background_color' => preg_match('/^#[0-9a-fA-F]{6}$/D', (string) ($data['background_color'] ?? '')) ? $data['background_color'] : '#FFFFFF',
            'enabled_elements' => $enabledElements,
            'elements' => $this->buildFlexibleElements($data, $enabledElements),
        ]);
    }

    protected function isAllowedArtworkPath(string $path): bool
    {
        if ($path === $this->record->background_image_path) {
            return true;
        }

        return str_starts_with($path, 'badge-template-backgrounds/'.$this->record->getKey().'/')
            && ! str_contains($path, '\\') && ! in_array('..', explode('/', $path), true);
    }

    protected function resolveArtworkPreviewUrl(mixed $state): ?string
    {
        if (is_array($state)) {
            $state = collect($state)->filter()->first();
        }

        if ($state instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
            return $state->temporaryUrl();
        }

        $path = $this->normalizeFileUploadPath($state);

        if (! $path) {
            return null;
        }

        if (! $this->isAllowedArtworkPath($path)) {
            return null;
        }

        return asset('storage/'.$path);
    }

    protected function detectArtworkDimensions(mixed $state): void
    {
        if (! ($this->data['match_artwork_size'] ?? false)) {
            return;
        }

        $file = is_array($state) ? collect($state)->filter()->first() : $state;
        if (! $file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
            return;
        }

        $dimensions = @getimagesize($file->getRealPath());
        if (! $dimensions || ! in_array($dimensions['mime'] ?? '', ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return;
        }

        [$width, $height] = $dimensions;
        if ($width < 100 || $height < 100 || $width > 5000 || $height > 5000 || $width * $height > 16000000) {
            Notification::make()->title('Artwork dimensions exceed canvas limits')
                ->body('Use 100–5000 px per side and at most 16 megapixels, or keep manual canvas dimensions.')
                ->warning()->send();
            return;
        }

        $oldWidth = max(1, (int) ($this->data['width'] ?? 420));
        $oldHeight = max(1, (int) ($this->data['height'] ?? 620));
        $sx = $width / $oldWidth;
        $sy = $height / $oldHeight;
        $scale = min($sx, $sy);
        foreach (array_keys($this->elementOptions()) as $key) {
            foreach (['x' => $sx, 'y' => $sy, 'max_width' => $sx, 'font_size' => $scale, 'min_font_size' => $scale, 'size' => $scale] as $suffix => $factor) {
                $field = $key.'_'.$suffix;
                if (isset($this->data[$field])) {
                    $min = match ($suffix) { 'max_width' => 100, 'size' => 20, 'x', 'y' => 0, default => 1 };
                    $max = in_array($suffix, ['font_size', 'min_font_size'], true) ? 500 : 5000;
                    $this->data[$field] = max($min, min($max, (int) round($this->data[$field] * $factor)));
                }
            }
        }
        foreach (['logo_x' => $sx, 'logo_y' => $sy, 'logo_width' => $sx, 'logo_height' => $sy] as $field => $factor) {
            if (isset($this->data[$field])) {
                $this->data[$field] = max(in_array($field, ['logo_x', 'logo_y'], true) ? 0 : 1, (int) round($this->data[$field] * $factor));
            }
        }
        $this->data['width'] = $width;
        $this->data['height'] = $height;
    }

    protected function photoConfig(array $data): array
    {
        return [
            'enabled' => ($data['render_mode'] ?? 'legacy') === 'custom_v1' && (bool) ($data['photo_enabled'] ?? false),
            'x' => max(0, min(5000, (int) ($data['photo_x'] ?? 20))),
            'y' => max(0, min(5000, (int) ($data['photo_y'] ?? 20))),
            'width' => max(1, min(5000, (int) ($data['photo_width'] ?? 80))),
            'height' => max(1, min(5000, (int) ($data['photo_height'] ?? 80))),
            'shape' => in_array($data['photo_shape'] ?? null, ['rectangle', 'rounded', 'circle'], true) ? $data['photo_shape'] : 'rectangle',
            'fit' => in_array($data['photo_fit'] ?? null, ['cover', 'contain'], true) ? $data['photo_fit'] : 'cover',
            'border_color' => preg_match('/^#[0-9a-fA-F]{6}$/D', (string) ($data['photo_border_color'] ?? '')) ? $data['photo_border_color'] : '#FFFFFF',
            'border_width' => max(0, min(50, (int) ($data['photo_border_width'] ?? 0))),
            'missing' => ($data['photo_missing'] ?? null) === 'hidden' ? 'hidden' : 'placeholder',
        ];
    }

    protected function logoConfig(array $data): array
    {
        return [
            'enabled' => ($data['render_mode'] ?? 'legacy') === 'custom_v1' && (bool) ($data['logo_enabled'] ?? false),
            'x' => max(0, min(5000, (int) ($data['logo_x'] ?? 20))),
            'y' => max(0, min(5000, (int) ($data['logo_y'] ?? 20))),
            'width' => max(1, min(5000, (int) ($data['logo_width'] ?? 80))),
            'height' => max(1, min(5000, (int) ($data['logo_height'] ?? 80))),
        ];
    }

    protected function normalizeDesignConfig(mixed $config): array
    {
        if (is_string($config)) {
            $config = json_decode($config, true) ?: [];
        }

        if (! is_array($config)) {
            return [];
        }

        if (isset($config['elements']) && is_array($config['elements'])) {
            $fixed = [];

            foreach ($config['elements'] as $element) {
                $key = $this->fixedKeyFromElementType(data_get($element, 'type'));

                if (! $key) {
                    continue;
                }

                $fixed[$key] = [
                    'x' => (int) data_get($element, 'x', $this->defaultElement($key)['x']),
                    'y' => (int) data_get($element, 'y', $this->defaultElement($key)['y']),
                    'font_size' => (int) data_get($element, 'font_size', $this->defaultElement($key)['font_size'] ?? 14),
                    'color' => data_get($element, 'color', $this->defaultElement($key)['color'] ?? '#FFFFFF'),
                    'background' => data_get($element, 'background', $this->defaultElement($key)['background'] ?? null),
                    'size' => (int) data_get($element, 'size', $this->defaultElement($key)['size'] ?? 120),
                    'visible' => (bool) data_get($element, 'visible', true),
                ];
            }

            // Custom rendering uses the fixed properties as its canonical layout.
            // Flexible elements supply missing values only; stale copies must
            // not override coordinates or typography when reopening a design.
            if (data_get($config, 'render_mode') === 'custom_v1') {
                foreach ($fixed as $key => $fallback) {
                    $config[$key] = array_replace($fallback, (array) ($config[$key] ?? []));
                }

                return $config;
            }

            return array_replace_recursive($config, $fixed);
        }

        return $config;
    }

    protected function resolveEnabledElements(array $config): array
    {
        if (isset($config['enabled_elements']) && is_array($config['enabled_elements'])) {
            return $this->normalizeEnabledElements($config['enabled_elements']);
        }

        $enabled = [];

        foreach (array_keys($this->elementOptions()) as $key) {
            if ((bool) data_get($config, "{$key}.visible", $key !== 'badge_type')) {
                $enabled[] = $key;
            }
        }

        return $enabled;
    }

    protected function normalizeEnabledElements(array $enabledElements): array
    {
        $validKeys = array_keys($this->elementOptions());

        return array_values(array_intersect($enabledElements, $validKeys));
    }

    protected function buildFixedConfig(array $data, array $enabledElements): array
    {
        $config = [
            'name' => [
                'x' => (int) ($data['name_x'] ?? 210),
                'y' => (int) ($data['name_y'] ?? 250),
                'font_size' => (int) ($data['name_font_size'] ?? 30),
                'font_weight' => 'bold',
                'color' => $data['name_color'] ?? '#FFFFFF',
                'align' => 'center',
                'visible' => in_array('name', $enabledElements, true),
            ],
            'category' => [
                'x' => (int) ($data['category_x'] ?? 210),
                'y' => (int) ($data['category_y'] ?? 315),
                'font_size' => (int) ($data['category_font_size'] ?? 18),
                'font_weight' => 'bold',
                'color' => $data['category_color'] ?? '#FFFFFF',
                'background' => $data['category_background'] ?? '#F99A12',
                'align' => 'center',
                'visible' => in_array('category', $enabledElements, true),
            ],
            'organization' => [
                'x' => (int) ($data['organization_x'] ?? 210),
                'y' => (int) ($data['organization_y'] ?? 360),
                'font_size' => (int) ($data['organization_font_size'] ?? 14),
                'font_weight' => '600',
                'color' => $data['organization_color'] ?? '#DBEAFE',
                'align' => 'center',
                'visible' => in_array('organization', $enabledElements, true),
            ],
            'position' => [
                'x' => (int) ($data['position_x'] ?? 210),
                'y' => (int) ($data['position_y'] ?? 385),
                'font_size' => (int) ($data['position_font_size'] ?? 13),
                'font_weight' => '400',
                'color' => $data['position_color'] ?? '#E0F2FE',
                'align' => 'center',
                'visible' => in_array('position', $enabledElements, true),
            ],
            'badge_number' => [
                'x' => (int) ($data['badge_number_x'] ?? 210),
                'y' => (int) ($data['badge_number_y'] ?? 420),
                'font_size' => (int) ($data['badge_number_font_size'] ?? 13),
                'font_weight' => 'bold',
                'color' => $data['badge_number_color'] ?? '#FFFFFF',
                'align' => 'center',
                'visible' => in_array('badge_number', $enabledElements, true),
            ],
            'badge_type' => [
                'x' => (int) ($data['badge_type_x'] ?? 210),
                'y' => (int) ($data['badge_type_y'] ?? 210),
                'font_size' => (int) ($data['badge_type_font_size'] ?? 13),
                'font_weight' => 'bold',
                'color' => $data['badge_type_color'] ?? '#FFFFFF',
                'align' => 'center',
                'visible' => in_array('badge_type', $enabledElements, true),
            ],
            'qr_code' => [
                'x' => (int) ($data['qr_code_x'] ?? 150),
                'y' => (int) ($data['qr_code_y'] ?? 465),
                'size' => (int) ($data['qr_code_size'] ?? 120),
                'visible' => in_array('qr_code', $enabledElements, true),
            ],
        ];
        foreach (['name', 'category', 'organization', 'position', 'badge_number', 'badge_type'] as $key) {
            $config[$key]['font_family'] = $data[$key.'_font_family'] ?? 'Bebas Neue';
            $config[$key]['font_weight'] = (string) ($data[$key.'_font_weight'] ?? '700');
            $config[$key]['align'] = $data[$key.'_align'] ?? 'center';
            $config[$key]['uppercase'] = (bool) ($data[$key.'_uppercase'] ?? in_array($key, ['name', 'category'], true));
            $config[$key]['width'] = (int) ($data[$key.'_max_width'] ?? max(100, (int) ($data['width'] ?? 420) - 40));
            $config[$key]['min_font_size'] = min((int) $config[$key]['font_size'], (int) ($data[$key.'_min_font_size'] ?? 8));
        }
        return $config;

    }

    protected function buildFlexibleElements(array $data, array $enabledElements): array
    {
        $elements = [];
        $fixed = $this->buildFixedConfig($data, $enabledElements);

        foreach (array_keys($this->elementOptions()) as $index => $key) {
            if (! in_array($key, $enabledElements, true)) {
                continue;
            }

            $default = $this->defaultElement($key);

            $element = [
                'id' => $key . '_001',
                'type' => $this->elementTypeFromKey($key),
                'key' => $key,
                'label' => $this->elementOptions()[$key],
                'x' => (int) ($data[$key . '_x'] ?? $default['x']),
                'y' => (int) ($data[$key . '_y'] ?? $default['y']),
                'visible' => true,
                'z_index' => ($index + 1) * 10,
            ];

            if ($key === 'qr_code') {
                $element['size'] = (int) ($data['qr_code_size'] ?? 120);
            } elseif ($key === 'category') {
                $element['font_size'] = (int) ($data['category_font_size'] ?? 18);
                $element['font_weight'] = '800';
                $element['color'] = $data['category_color'] ?? '#FFFFFF';
                $element['background'] = $data['category_background'] ?? '#F99A12';
                $element['align'] = 'center';
                $element['width'] = 230;
                $element['height'] = 38;
            } else {
                $element['font_size'] = (int) ($data[$key . '_font_size'] ?? $default['font_size']);
                $element['font_weight'] = $default['font_weight'];
                $element['color'] = $data[$key . '_color'] ?? $default['color'];
                $element['align'] = 'center';
                $element['width'] = 360;
            }

            $elements[] = array_replace($element, $fixed[$key]);
        }

        return $elements;
    }

    protected function defaultElement(string $key): array
    {
        return match ($key) {
            'name' => [
                'x' => 210,
                'y' => 250,
                'font_size' => 30,
                'font_weight' => '800',
                'color' => '#FFFFFF',
            ],
            'category' => [
                'x' => 210,
                'y' => 315,
                'font_size' => 18,
                'font_weight' => '800',
                'color' => '#FFFFFF',
                'background' => '#F99A12',
            ],
            'organization' => [
                'x' => 210,
                'y' => 360,
                'font_size' => 14,
                'font_weight' => '600',
                'color' => '#DBEAFE',
            ],
            'position' => [
                'x' => 210,
                'y' => 385,
                'font_size' => 13,
                'font_weight' => '500',
                'color' => '#E0F2FE',
            ],
            'badge_number' => [
                'x' => 210,
                'y' => 420,
                'font_size' => 13,
                'font_weight' => '800',
                'color' => '#FFFFFF',
            ],
            'badge_type' => ['x' => 210, 'y' => 210, 'font_size' => 13, 'font_weight' => '700', 'color' => '#FFFFFF'],
            'qr_code' => [
                'x' => 150,
                'y' => 465,
                'size' => 120,
            ],
            default => [
                'x' => 210,
                'y' => 300,
                'font_size' => 14,
                'font_weight' => '600',
                'color' => '#FFFFFF',
            ],
        };
    }

    protected function elementOptions(): array
    {
        return [
            'name' => 'Attendee Name',
            'category' => 'Category',
            'organization' => 'Organization',
            'position' => 'Position / Title',
            'badge_number' => 'Badge Number',
            'badge_type' => 'Badge Type',
            'qr_code' => 'QR Code',
        ];
    }

    protected function elementTypeFromKey(string $key): string
    {
        return match ($key) {
            'name' => 'attendee_name',
            'category' => 'category',
            'organization' => 'organization',
            'position' => 'position',
            'badge_number' => 'badge_number',
            'badge_type' => 'badge_type',
            'qr_code' => 'qr_code',
            default => $key,
        };
    }

    protected function fixedKeyFromElementType(?string $type): ?string
    {
        return match ($type) {
            'attendee_name', 'name', 'full_name' => 'name',
            'category' => 'category',
            'organization', 'organization_name' => 'organization',
            'position' => 'position',
            'badge_number' => 'badge_number',
            'badge_type' => 'badge_type',
            'qr_code' => 'qr_code',
            default => null,
        };
    }

    protected function normalizeFileUploadPath(mixed $path): ?string
    {
        if (is_array($path)) {
            $path = collect($path)->filter()->first();
        }

        return is_string($path) && filled($path) ? $path : null;
    }
}
