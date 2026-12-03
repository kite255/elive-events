<?php

namespace App\Filament\Resources\Events\Schemas;

use App\Models\CommunicationTemplate;
use App\Services\EventPresetService;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class EventForm
{
    private static function eventType(Get $get): ?string
    {
        $value = $get('event_type');

        return filled($value)
            ? (string) $value
            : null;
    }

    private static function advanced(Get $get): bool
    {
        return (bool) $get('show_advanced_features');
    }

    private static function showTicketing(Get $get): bool
    {
        if (filled($get('admission_mode'))) {
            return in_array($get('admission_mode'), ['tickets', 'combined', 'paid_combined'], true);
        }

        return self::advanced($get)
            || (bool) $get('ticketSetting.ticket_sales_enabled')
            || EventPresetService::usesTicketing(
                self::eventType($get)
            );
    }

    private static function showDonations(Get $get): bool
    {
        return self::advanced($get)
            || self::eventType($get) === 'charity_event';
    }

    private static function showRegistration(Get $get): bool
    {
        if (filled($get('admission_mode'))) {
            return in_array($get('admission_mode'), ['free_registration', 'paid_registration', 'combined', 'paid_combined'], true);
        }

        return self::advanced($get)
            || (bool) $get('registration_is_open') || (bool) $get('paymentSetting.payments_enabled')
            || EventPresetService::usesRegistration(
                self::eventType($get)
            );
    }

    private static function showSessions(Get $get): bool
    {
        return self::advanced($get)
            || (bool) $get('sessions_enabled')
            || EventPresetService::usesSessions(
                self::eventType($get)
            );
    }

    private static function showProfessionalFields(Get $get): bool
    {
        return self::advanced($get)
            || EventPresetService::usesProfessionalFields(
                self::eventType($get)
            );
    }

    private static function showBadges(Get $get): bool
    {
        return self::advanced($get)
            || EventPresetService::usesBadges(
                self::eventType($get)
            );
    }

    private static function showGuestRsvp(Get $get): bool
    {
        return self::advanced($get)
            || EventPresetService::usesGuestRsvp(
                self::eventType($get)
            );
    }

    private static function showForTypes(
        Get $get,
        array $eventTypes
    ): bool {
        return self::advanced($get)
            || in_array(
                self::eventType($get),
                $eventTypes,
                true
            );
    }

    private static function advancedFeaturesToggle(): Toggle
    {
        return Toggle::make('show_advanced_features')
            ->label('Show advanced features')
            ->helperText('Show additional configuration options.')
            ->default(false)
            ->live()
            ->dehydrated(false)
            ->columnSpanFull();
    }

    public static function configure(Schema $schema): Schema
    {
        $venue = Section::make('Venue')
            ->schema([
                        TextInput::make('venue')
                            ->label('Venue name')
                            ->placeholder('Enter venue name')
                            ->helperText(
                                'Additional venues can be assigned after creation.'
                            )
                            ->maxLength(255),

                        TextInput::make('venue_address')
                            ->label('Venue address')
                            ->maxLength(255),

                        TextInput::make('map_url')
                            ->label('Map link (optional)')
                            ->columnSpanFull()
                            ->placeholder('https://maps.google.com/...')
                            ->url()
                            ->maxLength(2048),

            ])
            ->columns(2);

        $schedule = Section::make('Date and time')
            ->schema([
                        Select::make('schedule_mode')
                            ->label('Schedule type')
                            ->options([
                                'single_day' =>
                                    'Single-day Event',

                                'multi_day' =>
                                    'Multi-day Event',
                            ])
                            ->default('single_day')
                            ->required()
                            ->live()
                            ->native(false)
                            ->columnSpanFull(),

                        DateTimePicker::make('starts_at')
                            ->label('Start date & time')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->seconds(false),

                        DateTimePicker::make('ends_at')
                            ->label('End date & time')
                            ->required(fn (string $operation, Get $get): bool => $operation === 'create' && $get('schedule_mode') === 'multi_day')
                            ->seconds(false)
                            ->afterOrEqual('starts_at'),

            ])
            ->columns(2);

        $sections = [
                Section::make('Basic information')
                    ->description(
                        'Provide the basic information about your event.'
                    )
                    ->schema([
                        Select::make('organization_id')
                            ->label('Organization')
                            ->relationship(
                                'organization',
                                'name'
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    $state,
                                    Set $set
                                ): void {
                                    $set(
                                        'registration_sms_template_id',
                                        null
                                    );

                                    $set(
                                        'ticket_delivery_email_template_id',
                                        null
                                    );

                                    $set(
                                        'ticket_delivery_sms_template_id',
                                        null
                                    );
                                }
                            ),

                        TextInput::make('name')
                            ->label('Event name')
                            ->placeholder('Enter event name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('slug')
                            ->label('Public URL slug')
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                table: 'events',
                                column: 'slug',
                                ignoreRecord: true,
                                modifyRuleUsing: function (
                                    $rule,
                                    Get $get
                                ) {
                                    return $rule->where(
                                        'organization_id',
                                        $get('organization_id')
                                    );
                                }
                            )
                            ->helperText(
                                'Must be unique within the selected organization.'
                            ),

                        TextInput::make('event_code')
                            ->label('Event Code')
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->helperText(
                                'Used for operational numbering and badges. Example: LC26 gives ELV-LC26-000001.'
                            )
                            ->placeholder('LC26')
                            ->maxLength(20)
                            ->unique(ignoreRecord: true)
                            ->alphaDash()
                            ->dehydrateStateUsing(
                                fn ($state) =>
                                    filled($state)
                                        ? strtoupper(
                                            (string) $state
                                        )
                                        : null
                            )
                            ->nullable(),

                        Textarea::make('description')
                            ->label('Description')
                            ->placeholder('Briefly describe your event')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Public event page')
                    ->description(
                        $schema->getOperation() === 'create' ? 'Configure the basic public page. More options are available after creation.' : 'Manage public visibility, event content and sharing.'
                    )
                    ->schema([
                        Toggle::make('show_on_elive_website')
                            ->label('Show on eLive Website')
                            ->helperText(
                                'When enabled, this event can appear in the public events section on elive.co.tz. Draft and cancelled events are never published there.'
                            )
                            ->default(false)
                            ->columnSpanFull(),

                        TextInput::make('public_theme')
                            ->label('Event theme (optional)')
                            ->placeholder('Enter event theme')
                            ->maxLength(255),

                        ...($schema->getOperation() === 'create' ? [] : [
                            Section::make('Merchandise Shop')
                                ->description('Choose whether this event shows its merchandise shop. Products and prices must be configured separately.')
                                ->schema([
                                    Toggle::make('merchandise_section_enabled')
                                        ->label('Show Merchandise Shop')
                                        ->helperText('Optional. When disabled, merchandise is hidden from this event.')
                                        ->default(false),
                                    Textarea::make('merchandise_shop_description')
                                        ->label('Merchandise Shop Description')
                                        ->helperText('Optional. Leave blank to use the general event merchandise description.')
                                        ->placeholder('Explore official event merchandise, discover your favourite items, and reserve yours today.')
                                        ->rows(3)
                                        ->maxLength(500),
                                ])
                                ->collapsible(),

                            Section::make('Social Sharing')
                                ->description(
                                    'Control how this event appears when its public link is shared on WhatsApp, Facebook and other social platforms.'
                                )
                                ->schema([
                                    FileUpload::make('social_share_image_path')
                                        ->label('Social Share Image')
                                        ->disk('public')
                                        ->directory('events/social-share')
                                        ->image()
                                        ->imageEditor()
                                        ->maxSize(5120)
                                        ->helperText(
                                            'Recommended size: 1200 × 630 px. If empty, the event banner is used as fallback.'
                                        )
                                        ->columnSpanFull(),

                                    TextInput::make('social_share_title')
                                        ->label('Share Title')
                                        ->maxLength(255)
                                        ->helperText(
                                            'Optional. Defaults to the event name.'
                                        )
                                        ->columnSpanFull(),

                                    Textarea::make('social_share_description')
                                        ->label('Share Description')
                                        ->rows(3)
                                        ->maxLength(300)
                                        ->helperText(
                                            'Optional. Defaults to the event description.'
                                        )
                                        ->columnSpanFull(),
                                ])
                                ->collapsible()
                                ->columnSpanFull(),

                            TextInput::make('ministry_years')
                                ->label('Years of Ministry / Experience')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(999)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showForTypes(
                                            $get,
                                            [
                                                'church_event',
                                                'concert',
                                                'cultural_event',
                                            ]
                                        )
                                ),

                            TextInput::make('group_members_count')
                                ->label('Group Members')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(9999)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showForTypes(
                                            $get,
                                            [
                                                'concert',
                                                'cultural_event',
                                                'church_event',
                                            ]
                                        )
                                ),

                            Repeater::make('public_highlights')
                                ->label('Additional Highlights')
                                ->schema([
                                    TextInput::make('value')
                                        ->label('Value')
                                        ->placeholder('Live Band')
                                        ->required()
                                        ->maxLength(100),
                                    TextInput::make('label')
                                        ->label('Label')
                                        ->placeholder('Experience')
                                        ->required()
                                        ->maxLength(100),
                                ])
                                ->columns(2)
                                ->defaultItems(0)
                                ->reorderable()
                                ->collapsible()
                                ->cloneable()
                                ->addActionLabel('Add Highlight')
                                ->columnSpanFull(),

                            Repeater::make('public_gallery')
                                ->label('Photo Gallery')
                                ->schema([
                                    FileUpload::make('image_path')
                                        ->label('Photo')
                                        ->disk('public')
                                        ->directory('events/gallery')
                                        ->image()
                                        ->imageEditor()
                                        ->maxSize(5120)
                                        ->required(),
                                    TextInput::make('caption')
                                        ->label('Caption')
                                        ->maxLength(255),
                                ])
                                ->columns(2)
                                ->defaultItems(0)
                                ->reorderable()
                                ->collapsible()
                                ->addActionLabel('Add Photo')
                                ->columnSpanFull(),

                            Repeater::make('public_speakers')
                                ->label('Speakers / Performers')
                                ->schema([
                                    TextInput::make('name')
                                        ->required()
                                        ->maxLength(255),
                                    TextInput::make('role')
                                        ->label('Role or Description')
                                        ->maxLength(255),
                                    FileUpload::make('image_path')
                                        ->label('Photo')
                                        ->disk('public')
                                        ->directory('events/speakers')
                                        ->image()
                                        ->imageEditor()
                                        ->maxSize(4096),
                                ])
                                ->columns(3)
                                ->defaultItems(0)
                                ->reorderable()
                                ->collapsible()
                                ->addActionLabel('Add Speaker or Performer')
                                ->columnSpanFull()
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showForTypes(
                                            $get,
                                            [
                                                'conference',
                                                'seminar',
                                                'workshop',
                                                'training',
                                                'corporate_event',
                                                'meeting',
                                                'networking_event',
                                                'product_launch',
                                                'exhibition',
                                                'expo',
                                                'trade_fair',
                                                'concert',
                                                'cultural_event',
                                                'church_event',
                                                'graduation',
                                                'vip_ceremony',
                                                'government_event',
                                                'webinar',
                                                'hybrid_event',
                                            ]
                                        )
                                ),

                            Repeater::make('public_faqs')
                                ->label('Frequently Asked Questions')
                                ->schema([
                                    TextInput::make('question')
                                        ->required()
                                        ->maxLength(255)
                                        ->columnSpanFull(),
                                    Textarea::make('answer')
                                        ->required()
                                        ->rows(3)
                                        ->columnSpanFull(),
                                ])
                                ->defaultItems(0)
                                ->reorderable()
                                ->collapsible()
                                ->cloneable()
                                ->addActionLabel('Add Question')
                                ->columnSpanFull(),

                            Textarea::make('dress_code')
                                ->label('Dress Code')
                                ->rows(3)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showForTypes(
                                            $get,
                                            [
                                                'wedding',
                                                'send_off',
                                                'engagement',
                                                'birthday',
                                                'graduation',
                                                'vip_ceremony',
                                                'government_event',
                                                'concert',
                                                'cultural_event',
                                            ]
                                        )
                                ),

                            Textarea::make('seating_policy')
                                ->label('Seating Information')
                                ->rows(3)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showForTypes(
                                            $get,
                                            [
                                                'wedding',
                                                'send_off',
                                                'engagement',
                                                'birthday',
                                                'graduation',
                                                'vip_ceremony',
                                                'government_event',
                                                'concert',
                                                'festival',
                                                'cultural_event',
                                            ]
                                        )
                                ),

                            Textarea::make('age_restriction')
                                ->label('Age Restrictions')
                                ->rows(3)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showForTypes(
                                            $get,
                                            [
                                                'concert',
                                                'festival',
                                                'cultural_event',
                                                'sports_event',
                                                'tournament',
                                                'bonanza',
                                            ]
                                        )
                                ),

                            Textarea::make('ticket_policy')
                                ->label('Ticket and Entry Policy')
                                ->rows(3)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showTicketing($get)
                                ),

                            Textarea::make('refund_policy')
                                ->label('Cancellation / Refund Policy')
                                ->rows(3)
                                ->visible(
                                    fn (Get $get): bool =>
                                        self::showTicketing($get)
                                ),

                            TextInput::make('organizer_contact_email')
                                ->label('Public Contact Email')
                                ->email()
                                ->maxLength(255),

                            TextInput::make('organizer_contact_phone')
                                ->label('Public Contact Phone')
                                ->tel()
                                ->maxLength(40),

                            TextInput::make('website_url')
                                ->label('Event Website')
                                ->url()
                                ->maxLength(2048),

                            TextInput::make('facebook_url')
                                ->label('Facebook Link')
                                ->url()
                                ->maxLength(2048),

                            TextInput::make('instagram_url')
                                ->label('Instagram Link')
                                ->url()
                                ->maxLength(2048),

                            TextInput::make('youtube_url')
                                ->label('YouTube Link')
                                ->url()
                                ->maxLength(2048),

                            TextInput::make('final_cta_title')
                                ->label('Final Call-to-Action Heading')
                                ->maxLength(255)
                                ->columnSpanFull(),

                            Textarea::make('final_cta_body')
                                ->label('Final Call-to-Action Message')
                                ->rows(4)
                                ->columnSpanFull(),
                        ]),
                    ])
                    ->columns(2)
                    ->collapsible(),

                Section::make('Event type')
                    ->description('Choose the type of event you are organizing.')
                    ->schema([
                        Select::make('event_type')
                            ->extraFieldWrapperAttributes(['class' => 'elive-event-type-field'])
                            ->label('Event Type')
                            ->options(
                                EventPresetService::groupedEventTypes()
                            )
                            ->required()
                            ->searchable()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    $state,
                                    $old,
                                    string $operation,
                                    Get $get,
                                    Set $set
                                ): void {
                                    if ($operation === 'create' && filled($state)) {
                                        $previous = EventPresetService::creationDefaults($old);

                                        foreach (EventPresetService::creationDefaults($state) as $field => $value) {
                                            // Admission is selected separately and must survive type changes.
                                            if (in_array($field, ['registration_is_open', 'ticketSetting.ticket_sales_enabled'], true)) {
                                                continue;
                                            }
                                            if (blank($old) || (array_key_exists($field, $previous) && $get($field) === $previous[$field])) {
                                                $set($field, $value);
                                            }
                                        }
                                    }

                                    if ($state !== 'other') {
                                        $set(
                                            'custom_event_type',
                                            null
                                        );
                                    }
                                }
                            )
                            ->helperText(fn (string $operation): ?string => $operation === 'create' ? null : 'Changing the type preserves existing operational settings.'),

                        TextInput::make(
                            'custom_event_type'
                        )
                            ->label('Custom Event Type')
                            ->placeholder(
                                'Example: Medical Research Symposium'
                            )
                            ->maxLength(255)
                            ->required(
                                fn (Get $get): bool =>
                                    $get('event_type')
                                    === 'other'
                            )
                            ->visible(
                                fn (Get $get): bool =>
                                    $get('event_type')
                                    === 'other'
                            ),

                        Placeholder::make('event_profile_information')
                            ->label('Recommended features')
                            ->visible(fn (Get $get): bool => filled($get('event_type')))
                            ->content(function (Get $get): \Illuminate\Contracts\View\View {
                                $profile = EventPresetService::featureProfile(self::eventType($get));
                                $labels = [
                                    'registration' => 'Registration',
                                    'ticketing' => 'Ticketing',
                                    'sessions' => 'Programme & sessions',
                                    'professional_fields' => 'Professional details',
                                    'badges' => 'Attendee badges',
                                    'guest_rsvp' => 'Guest information',
                                    'public_health_fields' => 'Health event fields',
                                ];

                                return view('filament.events.recommended-features', [
                                    'features' => array_values(array_intersect_key($labels, array_filter($profile))),
                                ]);
                            })
                            ->columnSpanFull(),

                        self::advancedFeaturesToggle()
                            ->visible(fn (string $operation): bool => $operation !== 'create'),
                    ])
                    ->collapsible(),

                Section::make('Donations / Fundraising')
                    ->description(
                        'Use donation campaigns when this event accepts financial or in-kind support.'
                    )
                    ->schema([
                        Placeholder::make('donation_campaign_information')
                            ->label('Donation Campaigns')
                            ->content(
                                'Create or manage a separate fundraising campaign under Donations → Campaigns. Campaigns can include payment instructions, progress, donor tracking, and a public image gallery.'
                            )
                            ->columnSpanFull(),
                    ])
                    ->visible(
                        fn (Get $get): bool =>
                            self::showDonations($get)
                    )
                    ->collapsible(),

                Section::make('Attendance capacity')
                    ->description(
                        'Set an optional attendance limit.'
                    )
                    ->schema([
                        TextInput::make('capacity')
                            ->label('Maximum attendees')
                            ->placeholder('Unlimited')
                            ->helperText(
                                'Leave empty for no overall limit. Ticket and session limits still apply.'
                            )
                            ->numeric()
                            ->minValue(1),

                        Toggle::make('show_seat_availability')
                            ->label('Show public availability')
                            ->helperText('Controls display only, not admission limits.')
                            ->default(true),

                        Toggle::make(
                            'registration_waitlist_enabled'
                        )
                            ->label('Enable waitlist')
                            ->default(false)
                            ->visible(fn (Get $get): bool => self::showRegistration($get)),

                        Select::make('status')
                            ->label('Status')
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->options([
                                'draft' => 'Draft',
                                'active' => 'Active',
                                'completed' => 'Completed',
                                'cancelled' => 'Cancelled',
                            ])
                            ->default('draft')
                            ->required()
                            ->native(false)
                            ->helperText(
                                'Save your settings and use Publish event to activate a draft.'
                            ),
                    ])
                    ->columns(2),

                Section::make('Ticket Sales')
                    ->description(
                        'Configure public admission ticket sales, checkout limits, reservation time, and ticket sales dates.'
                    )
                    ->relationship('ticketSetting')
                    ->schema([
                        Toggle::make(
                            'ticket_sales_enabled'
                        )
                            ->label('Enable Ticket Sales')
                            ->disabled(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated()
                            ->helperText(
                                'Allow customers to purchase admission tickets.'
                            )
                            ->default(false)
                            ->live(),

                        Placeholder::make(
                            'ticket_types_information'
                        )
                            ->label('Ticket Types')
                            ->content(
                                'After saving the event, create ticket types such as VIP, VVIP, Regular, Student, Early Bird, Sponsor, or another admission category.'
                            )
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->columnSpanFull(),

                        Select::make(
                            'reservation_minutes'
                        )
                            ->label(
                                'Ticket Reservation Time'
                            )
                            ->options([
                                5 => '5 minutes',
                                10 => '10 minutes',
                                15 => '15 minutes',
                                20 => '20 minutes',
                                30 => '30 minutes',
                            ])
                            ->default(15)
                            ->required(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->native(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->helperText(
                                'How long unpaid checkout temporarily reserves inventory.'
                            ),

                        TextInput::make(
                            'max_tickets_per_order'
                        )
                            ->label(
                                'Maximum Tickets Per Order'
                            )
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->default(10)
                            ->required(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            ),

                        Toggle::make(
                            'allow_guest_checkout'
                        )
                            ->label(
                                'Allow Guest Checkout'
                            )
                            ->helperText(
                                'Allow customers to purchase tickets without creating an account.'
                            )
                            ->default(true)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            ),

                        DateTimePicker::make(
                            'sales_start_at'
                        )
                            ->label('Ticket Sales Start')
                            ->seconds(false)
                            ->timezone(config('app.timezone'))
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->helperText(
                                'Optional. Times are entered in Tanzania local time. Leave empty to allow ticket sales immediately.'
                            ),

                        DateTimePicker::make(
                            'sales_end_at'
                        )
                            ->label('Ticket Sales End')
                            ->seconds(false)
                            ->timezone(config('app.timezone'))
                            ->afterOrEqual(
                                'sales_start_at'
                            )
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->helperText(
                                'Optional. Times are entered in Tanzania local time. Leave empty to keep sales open until manually disabled.'
                            ),

                        Placeholder::make(
                            'public_ticket_flow_information'
                        )
                            ->label('Public Ticket Flow')
                            ->content(
                                'Buyer selects ticket type → reservation → payment → payment verification → ticket issuance → My Tickets → secure QR ticket.'
                            )
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'ticket_sales_enabled'
                                    )
                            )
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showTicketing($get)
                    )
                    ->collapsible(),

                Section::make('Event Finance Settings')
                    ->description(
                        'Platform-admin settings for financial reporting and settlement. These rates do not automatically increase the registration checkout price.'
                    )
                    ->relationship('paymentSetting')
                    ->schema([
                        TextInput::make(
                            'platform_commission_rate'
                        )
                            ->label(
                                'eLive Commission Rate'
                            )
                            ->suffix('%')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.01)
                            ->live(onBlur: true)
                            ->default(7)
                            ->required()
                            ->helperText(
                                'Percentage retained by eLive from successful sales. Historical paid orders keep their original frozen commission.'
                            ),

                        TextInput::make(
                            'gateway_fee_rate'
                        )
                            ->label(
                                'Estimated gateway fee'
                            )
                            ->suffix('%')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.01)
                            ->live(onBlur: true)
                            ->default(0)
                            ->required()
                            ->helperText(
                                'Enter the rate from your merchant agreement. Actual provider charges may differ.'
                            ),

                        Select::make(
                            'gateway_fee_bearer'
                        )
                            ->label(
                                'Gateway fee allocation'
                            )
                            ->options([
                                'organizer' => 'Organizer',
                                'elive' => 'eLive',
                                'customer' => 'Customer',
                            ])
                            ->default('organizer')
                            ->live()
                            ->required()
                            ->native(false)
                            ->helperText(
                                'Organizer: reduces organizer net where fee accounting is supported. eLive or Customer: does not reduce organizer net. Customer allocation does not itself add a checkout surcharge.'
                            ),

                        Placeholder::make('registration_financial_preview')
                            ->label('Estimated registration breakdown')
                            ->visible(fn (Get $get): bool => (bool) $get('payments_enabled'))
                            ->content(function (Get $get): string {
                                try {
                                    $setting = new \App\Models\EventPaymentSetting([
                                        'platform_commission_rate' => $get('platform_commission_rate'),
                                        'gateway_fee_rate' => $get('gateway_fee_rate'),
                                        'gateway_fee_bearer' => $get('gateway_fee_bearer'),
                                    ]);
                                    $currency = (string) $get('currency');
                                    $snapshot = \App\Services\Payments\RegistrationFinancialSnapshot::calculate(
                                        (string) $get('registration_fee'), $currency, $setting
                                    );
                                    $format = fn (string $key): string => $currency.' '.number_format($snapshot[$key] / 100, 2);
                                    return 'Attendee pays: '.$format('gross_minor')
                                        .' | eLive commission: '.$format('commission_minor')
                                        .' | Estimated gateway fee: '.$format('estimated_gateway_minor')
                                        .' | Estimated organizer net: '.$format('estimated_organizer_net_minor');
                                } catch (\InvalidArgumentException | \Brick\Math\Exception\MathException $exception) {
                                    return 'Enter valid registration pricing and fee rates to see an estimate.';
                                }
                            })
                            ->columnSpanFull(),

                        Placeholder::make(
                            'finance_snapshot_information'
                        )
                            ->label(
                                'Rate changes'
                            )
                            ->content(
                                'Existing frozen order amounts are not recalculated. Registration payment fee accounting must be verified separately.'
                            )
                            ->columnSpanFull(),
                    ])
                    ->columns(3)
                    ->visible(
                        fn (Get $get): bool =>
                            auth()->user()?->isSuperAdmin() === true
                            && ($schema->getOperation() === 'create'
                                ? in_array($get('admission_mode'), ['paid_registration', 'tickets', 'combined', 'paid_combined'], true)
                                : (self::showTicketing($get) || self::showRegistration($get)))
                    )
                    ->collapsible(),

                Section::make('Event features')
                    ->description(
                        'Configure badges and programme participation. Add individual days and sessions after creation.'
                    )
                    ->schema([
                        Toggle::make(
                            'registration_auto_generate_badge'
                        )
                            ->label('Automatically generate attendee badges')
                            ->default(true)
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showRegistration($get) && self::showBadges($get)
                            ),

                        Toggle::make(
                            'registration_allow_day_selection'
                        )
                            ->label(
                                'Allow Attendees to Select Event Days'
                            )
                            ->default(true)
                            ->live()
                            ->visible(
                                fn (Get $get): bool =>
                                    $get('schedule_mode')
                                    === 'multi_day'
                            )
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if (! $state) {
                                        $set(
                                            'registration_allow_all_days',
                                            false
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_allow_all_days'
                        )
                            ->label(
                                'Allow "All Event Days" Selection'
                            )
                            ->default(true)
                            ->visible(
                                fn (Get $get): bool =>
                                    $get('schedule_mode')
                                        === 'multi_day'
                                    && (bool) $get(
                                        'registration_allow_day_selection'
                                    )
                            ),

                        Toggle::make('sessions_enabled')
                            ->label(
                                'Enable Sessions / Activities'
                            )
                            ->default(true)
                            ->live(),

                        Toggle::make(
                            'session_registration_enabled'
                        )
                            ->label(
                                'Allow Public Session Selection'
                            )
                            ->default(true)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'sessions_enabled'
                                    )
                            ),

                        Toggle::make(
                            'session_check_in_enabled'
                        )
                            ->label(
                                'Enable Session-level Check-in'
                            )
                            ->default(true)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'sessions_enabled'
                                    )
                            ),
                    ])
                    ->columns(2)
                    ->visible(
                        fn (Get $get): bool =>
                            $schema->getOperation() === 'create' || self::showSessions($get)
                    )
                    ->collapsible(),

                Section::make('Registration settings')
                    ->description(
                        fn (Get $get): string =>
                            self::showGuestRsvp($get)
                                ? 'Configure guest registration and RSVP-related behavior.'
                                : 'Control public attendee registration for this event.'
                    )
                    ->schema([
                        Toggle::make(
                            'registration_is_open'
                        )
                            ->label('Registration Open')
                            ->disabled(fn (string $operation): bool => $operation === 'create')
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->dehydrated()
                            ->default(false)
                            ->live(),

                        TextInput::make('registration_access_code_hash')
                            ->label('Registration access code')
                            ->password()
                            ->autocomplete('new-password')
                            ->minLength(8)
                            ->maxLength(72)
                            ->helperText(fn (string $operation): string => $operation === 'create' ? 'Optional. Enter at least 8 characters to restrict registration.' : 'Leave blank to preserve the existing code; enter a new code to rotate access.')
                            ->afterStateHydrated(fn (TextInput $component) => $component->state(null))
                            ->dehydrated(fn ($state): bool => filled($state))
                            ->dehydrateStateUsing(fn ($state): string => \Illuminate\Support\Facades\Hash::make($state)),

                        Toggle::make(
                            'registration_requires_approval'
                        )
                            ->label('Require registration approval')
                            ->default(false),





                    ])
                    ->columns(3)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showRegistration($get)
                    )
                    ->collapsible(),

                Section::make(
                    'Registration confirmations'
                )
                    ->description(
                        'Configure automatic confirmation messages for attendee or guest registration.'
                    )
                    ->schema([
                        Toggle::make(
                            'registration_sms_enabled'
                        )
                            ->label(
                                'Send confirmation SMS'
                            )
                            ->default(false)
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if ($state) {
                                        $set(
                                            'registration_show_phone',
                                            true
                                        );

                                        $set(
                                            'registration_require_phone',
                                            true
                                        );

                                        return;
                                    }

                                    $set(
                                        'registration_sms_template_id',
                                        null
                                    );
                                }
                            ),

                        Toggle::make(
                            'registration_email_enabled'
                        )
                            ->label(
                                'Send confirmation email'
                            )
                            ->default(true)
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if ($state) {
                                        $set(
                                            'registration_show_email',
                                            true
                                        );

                                        $set(
                                            'registration_require_email',
                                            true
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_whatsapp_enabled'
                        )
                            ->label(
                                'Send confirmation via WhatsApp'
                            )
                            ->default(false)
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if ($state) {
                                        $set(
                                            'registration_show_phone',
                                            true
                                        );

                                        $set(
                                            'registration_require_phone',
                                            true
                                        );
                                    }
                                }
                            ),

                        Select::make(
                            'registration_sms_template_id'
                        )
                            ->label(
                                'Registration SMS Template'
                            )
                            ->placeholder(
                                'Select SMS template'
                            )
                            ->options(
                                function (
                                    Get $get
                                ): array {
                                    $organizationId =
                                        $get(
                                            'organization_id'
                                        );

                                    if (
                                        blank(
                                            $organizationId
                                        )
                                    ) {
                                        return [];
                                    }

                                    return CommunicationTemplate::query()
                                        ->where(
                                            'organization_id',
                                            $organizationId
                                        )
                                        ->where(
                                            'channel',
                                            CommunicationTemplate::CHANNEL_SMS
                                        )
                                        ->where(
                                            'is_active',
                                            true
                                        )
                                        ->orderBy('name')
                                        ->pluck(
                                            'name',
                                            'id'
                                        )
                                        ->all();
                                }
                            )
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'registration_sms_enabled'
                                    )
                            )
                            ->required(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'registration_sms_enabled'
                                    )
                            ),

                        Placeholder::make(
                            'registration_channels_information'
                        )
                            ->label('How it works')
                            ->content(
                                'eLive Events queues only the communication channels enabled for this event.'
                            )
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->columnSpanFull(),
                    ])
                    ->columns(3)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showRegistration($get)
                    )
                    ->collapsible(),

                Section::make(
                    'Ticket delivery'
                )
                    ->description(
                        'Select the email and SMS templates used to deliver ticket access links after successful payment.'
                    )
                    ->schema([
                        Select::make(
                            'ticket_delivery_email_template_id'
                        )
                            ->label(
                                'Ticket Delivery Email Template'
                            )
                            ->placeholder(
                                'Use system default email template'
                            )
                            ->options(
                                function (
                                    Get $get
                                ): array {
                                    $organizationId =
                                        $get(
                                            'organization_id'
                                        );

                                    if (
                                        blank(
                                            $organizationId
                                        )
                                    ) {
                                        return [];
                                    }

                                    return CommunicationTemplate::query()
                                        ->where(
                                            'organization_id',
                                            $organizationId
                                        )
                                        ->where(
                                            'channel',
                                            CommunicationTemplate::CHANNEL_EMAIL
                                        )
                                        ->where(
                                            'key',
                                            CommunicationTemplate::KEY_TICKET_DELIVERY_EMAIL
                                        )
                                        ->where(
                                            'is_active',
                                            true
                                        )
                                        ->orderBy('name')
                                        ->pluck(
                                            'name',
                                            'id'
                                        )
                                        ->all();
                                }
                            )
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->helperText(
                                'Leave empty to use the system default ticket-delivery email.'
                            ),

                        Select::make(
                            'ticket_delivery_sms_template_id'
                        )
                            ->label(
                                'Ticket Delivery SMS Template'
                            )
                            ->placeholder(
                                'Use system default SMS template'
                            )
                            ->options(
                                function (
                                    Get $get
                                ): array {
                                    $organizationId =
                                        $get(
                                            'organization_id'
                                        );

                                    if (
                                        blank(
                                            $organizationId
                                        )
                                    ) {
                                        return [];
                                    }

                                    return CommunicationTemplate::query()
                                        ->where(
                                            'organization_id',
                                            $organizationId
                                        )
                                        ->where(
                                            'channel',
                                            CommunicationTemplate::CHANNEL_SMS
                                        )
                                        ->where(
                                            'key',
                                            CommunicationTemplate::KEY_TICKET_DELIVERY_SMS
                                        )
                                        ->where(
                                            'is_active',
                                            true
                                        )
                                        ->orderBy('name')
                                        ->pluck(
                                            'name',
                                            'id'
                                        )
                                        ->all();
                                }
                            )
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->helperText(
                                'Leave empty to use the system default ticket-delivery SMS.'
                            ),

                        Placeholder::make(
                            'ticket_delivery_channels_information'
                        )
                            ->label('Delivery priority')
                            ->content(
                                'WhatsApp is attempted first when available. Email is also sent when present, and SMS is used when WhatsApp is unavailable or permanently fails.'
                            )
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showTicketing($get)
                    )
                    ->collapsible(),

                Section::make(
                    'Registration Fields'
                )
                    ->description(
                        'Choose the information collected from attendees or guests.'
                    )
                    ->schema([
                        Toggle::make(
                            'registration_show_phone'
                        )
                            ->label('Show Phone Number')
                            ->default(true)
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if (! $state) {
                                        $set(
                                            'registration_require_phone',
                                            false
                                        );

                                        $set(
                                            'registration_sms_enabled',
                                            false
                                        );

                                        $set(
                                            'registration_whatsapp_enabled',
                                            false
                                        );

                                        $set(
                                            'registration_sms_template_id',
                                            null
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_require_phone'
                        )
                            ->label('Require Phone Number')
                            ->default(true)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'registration_show_phone'
                                    )
                            ),

                        Toggle::make(
                            'registration_show_email'
                        )
                            ->label('Show Email Address')
                            ->default(true)
                            ->live()
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if (! $state) {
                                        $set(
                                            'registration_require_email',
                                            false
                                        );

                                        $set(
                                            'registration_email_enabled',
                                            false
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_require_email'
                        )
                            ->label('Require Email Address')
                            ->default(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'registration_show_email'
                                    )
                            ),

                        Toggle::make(
                            'registration_show_organization'
                        )
                            ->label(
                                'Show Organization / Company'
                            )
                            ->default(false)
                            ->live()
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showProfessionalFields(
                                        $get
                                    )
                            )
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if (! $state) {
                                        $set(
                                            'registration_require_organization',
                                            false
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_require_organization'
                        )
                            ->label(
                                'Require Organization / Company'
                            )
                            ->default(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showProfessionalFields(
                                        $get
                                    )
                                    && (bool) $get(
                                        'registration_show_organization'
                                    )
                            ),

                        Toggle::make(
                            'registration_show_position'
                        )
                            ->label(
                                'Show Position / Title'
                            )
                            ->default(false)
                            ->live()
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showProfessionalFields(
                                        $get
                                    )
                            )
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if (! $state) {
                                        $set(
                                            'registration_require_position',
                                            false
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_require_position'
                        )
                            ->label(
                                'Require Position / Title'
                            )
                            ->default(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showProfessionalFields(
                                        $get
                                    )
                                    && (bool) $get(
                                        'registration_show_position'
                                    )
                            ),

                        Toggle::make(
                            'registration_show_category'
                        )
                            ->label(
                                'Show Attendee Category'
                            )
                            ->default(false)
                            ->live(),

                        Toggle::make(
                            'registration_require_category'
                        )
                            ->label(
                                'Require Attendee Category'
                            )
                            ->default(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'registration_show_category'
                                    )
                            ),

                        Toggle::make(
                            'registration_show_badge_type'
                        )
                            ->label('Show Badge Type')
                            ->default(false)
                            ->live()
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showBadges($get)
                            )
                            ->afterStateUpdated(
                                function (
                                    bool $state,
                                    Set $set
                                ): void {
                                    if (! $state) {
                                        $set(
                                            'registration_require_badge_type',
                                            false
                                        );
                                    }
                                }
                            ),

                        Toggle::make(
                            'registration_require_badge_type'
                        )
                            ->label('Require Badge Type')
                            ->default(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    self::showBadges($get)
                                    && (bool) $get(
                                        'registration_show_badge_type'
                                    )
                            ),
                    ])
                    ->columns(2)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showRegistration($get)
                    )
                    ->collapsible(),

                Section::make(
                    'Registration pricing'
                )
                    ->description(
                        'Set the amount attendees pay to register.'
                    )
                    ->relationship('paymentSetting')
                    ->schema([
                        Toggle::make(
                            'payments_enabled'
                        )
                            ->label(
                                'Enable Registration Payments'
                            )
                            ->disabled(fn (string $operation): bool => $operation === 'create')
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->dehydrated()
                            ->default(false)
                            ->live(),

                        Placeholder::make(
                            'registration_ticket_payment_note'
                        )
                            ->label(
                                'Registration vs Ticket Payment'
                            )
                            ->content(
                                'Use this section for paid attendee registration. Ticketed admission uses Ticket Types and Ticket Orders.'
                            )
                            ->visible(fn (string $operation): bool => $operation !== 'create')
                            ->columnSpanFull(),

                        Select::make('currency')
                            ->label('Currency')
                            ->options([
                                'TZS' =>
                                    'TZS - Tanzanian Shilling',

                                'USD' =>
                                    'USD - US Dollar',
                            ])
                            ->default('TZS')
                            ->live()
                            ->required(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'payments_enabled'
                                    )
                            )
                            ->native(false)
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'payments_enabled'
                                    )
                            ),

                        Select::make('registration_pricing_mode')
                            ->label('Pricing method')
                            ->options(['fixed' => 'Fixed event fee', 'category' => 'Category-based fees'])
                            ->default('fixed')
                            ->required()
                            ->rules(['in:fixed,category'])
                            ->live()
                            ->native(false)
                            ->visible(fn (Get $get): bool => config('registration.category_pricing_enabled') && (bool) $get('payments_enabled'))
                            ->helperText(fn (Get $get): ?string => $get('registration_pricing_mode') === 'category' ? 'Set individual fees in Participant Types after creation.' : null),

                        TextInput::make(
                            'registration_fee'
                        )
                            ->label(fn (Get $get): string => $get('registration_pricing_mode') === 'category' ? 'Default registration fee' : 'Registration fee')
                            ->helperText(fn (Get $get): ?string => $get('registration_pricing_mode') === 'category' ? 'Categories without an override inherit this amount.' : null)
                            ->prefix(
                                fn (Get $get): string =>
                                    (string) (
                                        $get('currency')
                                        ?: 'TZS'
                                    )
                            )
                            ->numeric()
                            ->minValue(0.01)
                            ->step(0.01)
                            ->live(onBlur: true)
                            ->default(0)
                            ->required(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'payments_enabled'
                                    )
                            )
                            ->visible(
                                fn (Get $get): bool =>
                                    (bool) $get(
                                        'payments_enabled'
                                    )
                            ),


                        Section::make('Payment requirements')
                            ->schema([
                                Toggle::make(
                                    'payment_required_before_confirmation'
                                )
                                    ->label(
                                        'Require payment before confirmation'
                                    )
                                    ->default(true)
                                    ->visible(
                                        fn (Get $get): bool =>
                                            (bool) $get(
                                                'payments_enabled'
                                            )
                                    ),

                                Toggle::make(
                                    'payment_required_before_badge'
                                )
                                    ->label(
                                        'Require payment before badge release'
                                    )
                                    ->default(true)
                                    ->visible(
                                        fn (Get $get): bool =>
                                            (bool) $get(
                                                'payments_enabled'
                                            )
                                            && self::showBadges(
                                                $get
                                            )
                                    ),

                                Toggle::make(
                                    'block_check_in_if_unpaid'
                                )
                                    ->label(
                                        'Block unpaid check-in'
                                    )
                                    ->default(true)
                                    ->visible(
                                        fn (Get $get): bool =>
                                            (bool) $get(
                                                'payments_enabled'
                                            )
                                    ),

                            ])
                            ->columns(2)
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => (bool) $get('payments_enabled')),

                        Section::make('Advanced payment settings')
                            ->schema([
                                Toggle::make(
                                    'allow_manual_payment'
                                )
                                    ->label(
                                        'Allow Manual Payment Confirmation'
                                    )
                                    ->default(false)
                                    ->visible(
                                        fn (Get $get): bool =>
                                            (bool) $get(
                                                'payments_enabled'
                                            )
                                    ),
                            ])
                            ->collapsible()->collapsed()
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => (bool) $get('payments_enabled')),
                    ])
                    ->columns(2)
                    ->visible(
                        fn (Get $get): bool =>
                            ($schema->getOperation() === 'create'
                                ? in_array($get('admission_mode'), ['paid_registration', 'paid_combined'], true)
                                : self::showRegistration($get))
                    )
                    ->collapsible(),

                Section::make(
                    'Manual / Offline Payment Instructions'
                )
                    ->description(
                        'Optional instructions for mobile money, bank transfer, contributions, or other offline payments.'
                    )
                    ->schema([
                        TextInput::make(
                            'payment_method'
                        )
                            ->label('Payment Method')
                            ->placeholder(
                                'Example: Vodacom M-Pesa'
                            )
                            ->maxLength(255),

                        TextInput::make(
                            'payment_account_name'
                        )
                            ->label(
                                'Payment Account Name'
                            )
                            ->maxLength(255),

                        TextInput::make(
                            'payment_account_number'
                        )
                            ->label(
                                'Payment Account Number'
                            )
                            ->maxLength(255),

                        Textarea::make(
                            'payment_instructions'
                        )
                            ->label(
                                'Payment Instructions'
                            )
                            ->rows(4)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showRegistration($get)
                            || self::showGuestRsvp($get)
                    )
                    ->collapsible()
                    ->collapsed(),

                Section::make('Event branding')
                    ->description(
                        'Upload a cover image and optional logo for your public event pages.'
                    )
                    ->schema([
                        FileUpload::make(
                            'registration_banner_image_path'
                        )
                            ->label('Event Cover Image')
                            ->disk('public')
                            ->directory(
                                'event-registration/banners'
                            )
                            ->image()
                            ->imageEditor()
                            ->imagePreviewHeight('220')
                            ->downloadable()
                            ->openable()
                            ->maxSize(4096)
                            ->helperText(
                                'Recommended: a wide 16:9 image such as 1600 × 900 px. Used as the main event or ticket-page cover image.'
                            )
                            ->columnSpanFull(),

                        FileUpload::make(
                            'registration_logo_path'
                        )
                            ->label('Event Logo')
                            ->disk('public')
                            ->directory(
                                'event-registration/logos'
                            )
                            ->image()
                            ->imageEditor()
                            ->imagePreviewHeight('140')
                            ->downloadable()
                            ->openable()
                            ->maxSize(2048)
                            ->helperText(
                                'Optional event-specific logo. PNG with a transparent background is recommended.'
                            ),
                    ])
                    ->columns(2)
                    ->collapsible(),

                Section::make('Registration colors')
                    ->description(
                        'Customize colors used on the public attendee or guest registration experience.'
                    )
                    ->schema([
                        ColorPicker::make(
                            'registration_primary_color'
                        )
                            ->label('Primary Color')
                            ->default('#161943'),

                        ColorPicker::make(
                            'registration_background_color'
                        )
                            ->label('Background Color')
                            ->default('#F8FAFC'),

                        ColorPicker::make(
                            'registration_button_color'
                        )
                            ->label('Button Color')
                            ->default('#161943'),
                    ])
                    ->columns(3)
                    ->visible(
                        fn (Get $get): bool =>
                            self::showRegistration($get)
                    )
                    ->collapsible()
                    ->collapsed(),
        ];

        $registrationMessages = Section::make('Registration page messages')
            ->description('Customize the messages attendees see during registration.')
            ->schema([
                        TextInput::make(
                            'registration_welcome_title'
                        )
                            ->label('Welcome Title')
                            ->maxLength(255)
                            ->placeholder(
                                fn (Get $get): string =>
                                    self::showGuestRsvp($get)
                                        ? 'RSVP for this event'
                                        : 'Register for this event'
                            ),

                        Textarea::make(
                            'registration_welcome_message'
                        )
                            ->label('Welcome Message')
                            ->rows(3)
                            ->placeholder(
                                'Complete the form below.'
                            )
                            ->columnSpanFull(),

                        ...($schema->getOperation() === 'create' ? [
                            Section::make('Customize registration appearance')
                                ->schema([
                                    Textarea::make(
                                        'registration_success_message'
                                    )
                                        ->label('Success Message')
                                        ->rows(3)
                                        ->placeholder(
                                            'Thank you. Your response has been received.'
                                        )
                                        ->columnSpanFull(),

                                    Textarea::make(
                                        'registration_waitlist_message'
                                    )
                                        ->label('Waitlist Message')
                                        ->rows(3)
                                        ->placeholder(
                                            'This event is currently full. You have been added to the waitlist.'
                                        )
                                        ->columnSpanFull(),
                                    $sections[15],
                                ])
                                ->collapsible()->collapsed()
                                ->columnSpanFull(),
                        ] : [
                        Textarea::make(
                            'registration_success_message'
                        )
                            ->label('Success Message')
                            ->rows(3)
                            ->placeholder(
                                'Thank you. Your response has been received.'
                            )
                            ->columnSpanFull(),

                        Textarea::make(
                            'registration_waitlist_message'
                        )
                            ->label('Waitlist Message')
                            ->rows(3)
                            ->placeholder(
                                'This event is currently full. You have been added to the waitlist.'
                            )
                            ->columnSpanFull(),
                        ]),
            ])
            ->columns(2)
            ->visible(fn (Get $get): bool => self::showRegistration($get))
            ->collapsible();

        // Use the same field definitions for editing, organized into task-based tabs.
        if ($schema->getOperation() !== 'create') {
            return $schema->components([
                Tabs::make('Event configuration')
                    ->extraAttributes(['class' => 'elive-event-configuration'])
                    ->tabs([
                        Tab::make('General')
                            ->icon('heroicon-o-calendar-days')
                            ->schema([$sections[2], $sections[0], $schedule, $venue, $sections[4]]),
                        Tab::make('Registration')
                            ->icon('heroicon-o-clipboard-document-list')
                            ->schema([$sections[8], $registrationMessages, $sections[11], $sections[15]]),
                        Tab::make('Tickets and payments')
                            ->icon('heroicon-o-ticket')
                            ->schema([$sections[5], $sections[12], $sections[6], $sections[13], $sections[3]]),
                        Tab::make('Programme')
                            ->icon('heroicon-o-clock')
                            ->schema([$sections[7]]),
                        Tab::make('Public page and media')
                            ->icon('heroicon-o-photo')
                            ->schema([$sections[14], $sections[1]]),
                        Tab::make('Communications')
                            ->icon('heroicon-o-envelope')
                            ->schema([$sections[9], $sections[10]]),
                    ])
                    ->columnSpanFull(),
            ]);
        }

        // Optional presentation settings remain available without overwhelming draft creation.
        foreach ([5, 6, 10, 11, 13] as $optionalSection) {
            $sections[$optionalSection]->collapsible()->collapsed();
        }
        $registrationMessages->heading('Registration appearance');

        $communication = Section::make('Communication')
            ->description('Choose confirmation and delivery channels. Manage campaigns and reminders after creating the event.')
            ->schema([$sections[9], $sections[10]])
            ->visible(fn (Get $get): bool => self::showRegistration($get) || self::showTicketing($get))
            ->collapsible();

        $advancedSettings = Section::make('Advanced settings')
            ->schema([self::advancedFeaturesToggle(), $sections[5], $sections[3], $sections[13]])
            ->collapsible()->collapsed();

        $draftNotice = Section::make('Save as draft')
            ->schema([
                Placeholder::make('draft_creation_notice')
                    ->hiddenLabel()
                    ->content('Configure additional event settings after creation and publish when ready. Saving a draft does not publish the event.'),
            ])
            ->columnSpanFull();

        $admission = Section::make('Admission method')
            ->description('Choose how attendees access your event.')
            ->schema([
                \Filament\Forms\Components\Radio::make('admission_mode')
                    ->label('Admission method')
                    ->options([
                        'free_registration' => 'Free registration',
                        'paid_registration' => 'Paid registration',
                        'tickets' => 'Ticket sales',
                        'manual' => 'Manual registration',
                        'combined' => 'Free registration & tickets',
                        'paid_combined' => 'Paid registration & tickets',
                    ])
                    ->descriptions([
                        'free_registration' => 'Attendees register without paying.',
                        'paid_registration' => 'Attendees pay a registration fee.',
                        'tickets' => 'Attendees purchase event tickets.',
                        'combined' => 'Free registration and separate ticket sales.',
                        'paid_combined' => 'Separate registration fees and ticket purchases.',
                        'manual' => 'Manage attendees without public registration or ticket sales.',
                    ])
                    ->columns(['default' => 1, 'md' => 2])
                    ->gridDirection(\Filament\Support\Enums\GridDirection::Row)
                    ->hiddenLabel()
                    ->extraAttributes(['class' => 'elive-admission-options'])
                    ->default('manual')
                    ->required()
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('registration_is_open', in_array($state, ['free_registration', 'paid_registration', 'combined', 'paid_combined'], true));
                        $set('ticketSetting.ticket_sales_enabled', in_array($state, ['tickets', 'combined', 'paid_combined'], true));
                        $set('paymentSetting.payments_enabled', in_array($state, ['paid_registration', 'paid_combined'], true));

                        if (! in_array($state, ['free_registration', 'paid_registration', 'combined', 'paid_combined'], true)) {
                            $set('registration_access_code_hash', null);
                        }
                    }),
            ]);

        return $schema->components([
            Wizard::make([
                Step::make('Event type')
                    ->description('Choose the event category')
                    ->schema([$sections[2]]),
                Step::make('Event details')
                    ->description('Set the name, schedule and venue')
                    ->schema([$sections[0], $schedule, $venue]),
                Step::make('Admission and features')
                    ->description('Set admission, pricing and event features')
                    ->schema([$admission, $sections[12], $sections[4], $sections[8], $sections[7], $sections[11], $sections[6], $advancedSettings]),
                Step::make('Appearance and communication')
                    ->description('Customize the public experience')
                    ->schema([$sections[14], $sections[1], $registrationMessages, $communication, $draftNotice]),
            ])
                ->nextAction(fn (\Filament\Actions\Action $action) => $action->color('info')->icon('heroicon-o-arrow-right'))
                ->cancelAction(new \Illuminate\Support\HtmlString(
                    \Illuminate\Support\Facades\Blade::render('<x-filament::button tag="a" color="gray" :href="$url">Cancel</x-filament::button>', [
                        'url' => \App\Filament\Resources\Events\EventResource::getUrl('index'),
                    ])
                ))
                ->submitAction(new \Illuminate\Support\HtmlString(
                    \Illuminate\Support\Facades\Blade::render('<x-filament::button type="submit" color="info" wire:loading.attr="disabled" wire:target="create">Create draft event</x-filament::button>')
                ))
                ->extraAttributes(['class' => 'elive-event-creation-wizard'])
                ->columnSpanFull(),
        ]);
    }
}
