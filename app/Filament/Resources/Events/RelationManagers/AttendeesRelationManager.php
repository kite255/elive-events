<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use App\Services\EventPresetService;
use App\Filament\Pages\BadgePrintStation;
use App\Filament\Resources\Attendees\AttendeeResource;
use App\Services\BadgeDeliveryService;
use App\Services\BadgeGenerationService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Js;
use Throwable;

class AttendeesRelationManager extends RelationManager
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user instanceof \App\Models\User
            && ! $user->is_gate_staff
            && $ownerRecord instanceof Event
            && $ownerRecord->isAccessibleBy($user)
            && (EventPresetService::usesRegistration($ownerRecord->event_type) || EventPresetService::usesGuestRsvp($ownerRecord->event_type));
    }

    protected static string $relationship = 'attendees';

    protected static ?string $title = 'Event Attendees';

    protected static ?string $modelLabel = 'Attendee';

    protected static ?string $pluralModelLabel = 'Attendees';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                TextInput::make('full_name')
                    ->label('Full Name')
                    ->required()
                    ->maxLength(255),

                TextInput::make('phone')
                    ->label('Phone')
                    ->tel()
                    ->maxLength(50),

                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->maxLength(255),

                TextInput::make('organization_name')
                    ->label('Organization')
                    ->maxLength(255),

                TextInput::make('position')
                    ->label('Position / Title')
                    ->maxLength(255),

                Select::make('category_id')
                    ->label('Category')
                    ->relationship('category', 'name', modifyQueryUsing: fn ($query) => $query->where('event_id', $this->getOwnerRecord()->id))
                    ->rule(fn () => \Illuminate\Validation\Rule::exists('attendee_categories', 'id')->where('event_id', $this->getOwnerRecord()->id))
                    ->searchable()
                    ->preload(),

                Select::make('badge_type_id')
                    ->label('Badge Type')
                    ->relationship('badgeType', 'name', modifyQueryUsing: fn ($query) => $query->where('event_id', $this->getOwnerRecord()->id)->where('is_active', true))
                    ->rule(fn () => \Illuminate\Validation\Rule::exists('badge_types', 'id')->where('event_id', $this->getOwnerRecord()->id)->where('is_active', true))
                    ->searchable()
                    ->preload(),

                Select::make('status')
                    ->label('Status')
                    ->options([
                        'pending_approval' => 'Pending Approval',
                        'waitlisted' => 'Waitlisted',
                        'registered' => 'Registered',
                        'confirmed' => 'Confirmed',
                        'approved' => 'Approved',
                        'checked_in' => 'Checked In',
                        'cancelled' => 'Cancelled',
                        'rejected' => 'Rejected',
                    ])
                    ->default('registered')
                    ->required(),

                Select::make('registration_source')
                    ->label('Source')
                    ->options([
                        'manual' => 'Manual',
                        'public' => 'Public Form',
                        'import' => 'Excel Import',
                        'onsite' => 'Onsite',
                    ])
                    ->default('manual')
                    ->required(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        $attendeeColumns = array_fill_keys(DbSchema::getColumnListing('attendees'), true);

        $badgeAvailability = new \App\Support\AttendeeBadgeAvailability(
            app(\App\Services\RegistrationCommunicationEligibility::class),
        );

        return $table
            ->recordTitleAttribute('full_name')
            ->columns([
                TextColumn::make('full_name')
                    ->label('Attendee')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('category.name')
                    ->label('Category')
                    ->badge()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('badgeType.name')
                    ->label('Badge Type')
                    ->badge()
                    ->toggleable(),

                TextColumn::make('badge_number')
                    ->label('Badge No.')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('selected_days')
                    ->label('Registered Days')
                    ->getStateUsing(function ($record): string {
                        if (! $record->relationLoaded('eventDays')) {
                            $record->load('eventDays');
                        }

                        if ($record->eventDays->isEmpty()) {
                            return 'General event';
                        }

                        return $record->eventDays
                            ->sortBy([
                                ['event_date', 'asc'],
                                ['display_order', 'asc'],
                                ['id', 'asc'],
                            ])
                            ->map(function ($day): string {
                                if ($day->event_date) {
                                    return $day->name
                                        . ' · '
                                        . $day->event_date->format('d M');
                                }

                                return $day->name;
                            })
                            ->implode(', ');
                    })
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('merchandise_total')
                    ->label('Order Total')
                    ->getStateUsing(function ($record): string {
                        $selections = $record->merchandiseSelections;

                        if ($selections->isEmpty()) {
                            return 'No order';
                        }

                        $currency = $selections
                            ->pluck('currency')
                            ->filter()
                            ->first() ?: 'TZS';

                        $total = (float) $selections
                            ->sum(
                                fn ($selection) =>
                                    (float) ($selection->total_price ?? 0)
                            );

                        return $total > 0
                            ? $currency . ' ' . number_format($total, 2)
                            : 'Free';
                    })
                    ->badge()
                    ->toggleable(),

                TextColumn::make('phone')
                    ->label('Phone')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'pending_approval' => 'warning',
                        'waitlisted' => 'warning',
                        'registered' => 'gray',
                        'confirmed', 'approved' => 'success',
                        'checked_in' => 'info',
                        'cancelled', 'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'pending_approval' => 'Pending Approval',
                        'waitlisted' => 'Waitlisted',
                        'registered' => 'Registered',
                        'confirmed' => 'Confirmed',
                        'approved' => 'Approved',
                        'checked_in' => 'Checked In',
                        'cancelled' => 'Cancelled',
                        'rejected' => 'Rejected',
                        default => ucfirst((string) $state),
                    })
                    ->sortable(),

                TextColumn::make('registration_source')
                    ->label('Source')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'public' => 'success',
                        'import' => 'primary',
                        'onsite' => 'warning',
                        'manual' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'manual' => 'Manual',
                        'public' => 'Public Form',
                        'import' => 'Excel Import',
                        'onsite' => 'Onsite',
                        default => ucfirst((string) $state),
                    })
                    ->sortable(),

                TextColumn::make('badge_status')
                    ->label('Badge Status')
                    ->badge()
                    ->default('pending')
                    ->color(fn (?string $state): string => match ($state) {
                        'generating' => 'warning',
                        'generated' => 'success',
                        'failed' => 'danger',
                        'printed' => 'info',
                        default => 'gray',
                    })
                    ->visible(fn (): bool => isset($attendeeColumns['badge_status']))
                    ->sortable(),

                IconColumn::make('badge_path')
                    ->label('Badge')
                    ->boolean()
                    ->getStateUsing(fn ($record): bool => filled($record->badge_path))
                    ->toggleable(isToggledHiddenByDefault: true),

                IconColumn::make('public_token')
                    ->label('Public Link')
                    ->boolean()
                    ->getStateUsing(fn ($record): bool => filled($record->public_token))
                    ->visible(fn (): bool => isset($attendeeColumns['public_token']))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('attendance_status')
                    ->label('Attendance')
                    ->badge()
                    ->getStateUsing(
                        fn ($record): string =>
                            filled($record->checked_in_at)
                                ? 'attended'
                                : 'not_checked_in'
                    )
                    ->formatStateUsing(
                        fn (string $state): string => match ($state) {
                            'attended' => 'Attended',
                            default => 'Not Checked In',
                        }
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'attended' => 'success',
                            default => 'gray',
                        }
                    )
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('organization_name')
                    ->label('Organization')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('position')
                    ->label('Position')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('registered_at')
                    ->label('Registered')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('checked_in_at')
                    ->label('Checked In At')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Category')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('badge_type')
                    ->label('Badge Type')
                    ->relationship('badgeType', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('event_day')
                    ->label('Registered Day')
                    ->relationship('eventDays', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('attendance')
                    ->label('Attendance')
                    ->options([
                        'checked_in' => 'Attended',
                        'not_checked_in' => 'Not Checked In',
                    ])
                    ->query(function ($query, array $data) {
                        return match ($data['value'] ?? null) {
                            'checked_in' =>
                                $query->whereNotNull(
                                    'attendees.checked_in_at'
                                ),

                            'not_checked_in' =>
                                $query->whereNull(
                                    'attendees.checked_in_at'
                                ),

                            default => $query,
                        };
                    }),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending_approval' => 'Pending Approval',
                        'waitlisted' => 'Waitlisted',
                        'registered' => 'Registered',
                        'confirmed' => 'Confirmed',
                        'approved' => 'Approved',
                        'checked_in' => 'Checked In',
                        'cancelled' => 'Cancelled',
                        'rejected' => 'Rejected',
                    ]),

                SelectFilter::make('registration_source')
                    ->label('Registration Source')
                    ->options([
                        'manual' => 'Manual',
                        'public' => 'Public Form',
                        'import' => 'Excel Import',
                        'onsite' => 'Onsite',
                    ]),

                SelectFilter::make('badge_status')
                    ->label('Badge Status')
                    ->visible(fn (): bool => isset($attendeeColumns['badge_status']))
                    ->options([
                        'pending' => 'Pending',
                        'generating' => 'Generating',
                        'generated' => 'Generated',
                        'failed' => 'Failed',
                        'printed' => 'Printed',
                    ]),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add Attendee')
                    ->visible(
                        fn (): bool =>
                            AttendeeResource::canCreate()
                    )
                    ->mutateDataUsing(function (array $data): array {
                        $data['event_id'] = $this->getOwnerRecord()->id;

                        return $data;
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('view_attendee')
                        ->label('View Attendee')
                        ->icon('heroicon-o-user')
                        ->color('gray')
                        ->url(
                            fn ($record): string =>
                                AttendeeResource::getUrl(
                                    'view',
                                    ['record' => $record]
                                )
                        ),

                    Action::make('badge_print_station')
                        ->label('Badge Print Station')
                        ->icon('heroicon-o-printer')
                        ->color('primary')
                        ->visible(
                            fn ($record): bool =>
                                ! (auth()->user()?->isTicketOrganizer() ?? false)
                                && AttendeeResource::canManageBadge(
                                    $record
                                )
                        )
                        ->url(
                            fn ($record): string =>
                                BadgePrintStation::getUrl([
                                    'attendee' =>
                                        (int) $record->getKey(),
                                ])
                        ),

                    Action::make('view_registration_details')
                        ->label('View Registration Details')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->modalHeading(
                            fn ($record): string =>
                                'Registration Details — ' . $record->full_name
                        )
                        ->modalWidth('7xl')
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Close')
                        ->modalContent(function ($record) {
                            $record->loadMissing([
                                'eventDays',
                                'category',
                                'badgeType',
                                'registrationAnswers.registrationField',
                                'merchandiseSelections.merchandise',
                                'merchandiseSelections.variant',
                            ]);

                            return view(
                                'filament.resources.events.relation-managers.attendee-registration-details',
                                [
                                    'attendee' => $record,
                                ]
                            );
                        }),

                    Action::make('open_public_page')
                        ->label('Open Public Page')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->color('success')
                        ->visible(fn ($record): bool => filled($record->public_token))
                        ->url(fn ($record): string => $record->publicUrl())
                        ->openUrlInNewTab(),

                    Action::make('copy_public_link')
                        ->label('Copy Public Link')
                        ->icon('heroicon-o-clipboard-document')
                        ->color('gray')
                        ->visible(fn ($record): bool => filled($record->public_token))
                        ->extraAttributes(fn ($record) => [
                            'x-on:click' => 'navigator.clipboard.writeText(' . Js::from($record->publicUrl()) . ')',
                        ])
                        ->action(function ($record): void {
                            Notification::make()
                                ->title('Public link copied')
                                ->body($record->publicUrl())
                                ->success()
                                ->send();
                        }),

                    Action::make('copy_badge_link')
                        ->label('Copy Badge Link')
                        ->icon('heroicon-o-link')
                        ->color('primary')
                        ->visible(fn ($record): bool => filled($record->public_token))
                        ->extraAttributes(fn ($record) => [
                            'x-on:click' => 'navigator.clipboard.writeText(' . Js::from($record->publicUrl()) . ')',
                        ])
                        ->action(function ($record): void {
                            Notification::make()
                                ->title('Badge/status link copied')
                                ->body($record->publicUrl())
                                ->success()
                                ->send();
                        }),

                    Action::make('approve_registration')
                        ->label('Approve Registration')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn ($record): bool => $record->status === 'pending_approval')
                        ->requiresConfirmation()
                        ->modalHeading('Approve registration?')
                        ->modalDescription('Approval is saved first. Confirmation and badge release follow payment eligibility.')
                        ->action(function ($record): void {
                            try {
                                $record = app(\App\Services\RegistrationStatusService::class)->transition($record, auth()->user(), 'pending_approval', 'registered');
                            } catch (\Illuminate\Validation\ValidationException $exception) {
                                Notification::make()->title('Registration not changed')->body($exception->validator->errors()->first())->warning()->send();
                                return;
                            }

                            try {
                                if ($record->status === 'registered') {
                                    \App\Jobs\GeneratePublicRegistrationBadge::dispatch($record->id)->afterCommit();
                                    app(\App\Services\AutomaticCommunicationService::class)->handleRegistration($record->fresh());
                                }
                                Notification::make()->title('Registration status updated')
                                    ->body('Current status: '.str_replace('_', ' ', $record->status).'. Confirmation and badge release follow payment eligibility.')
                                    ->success()->send();
                            } catch (Throwable $e) {
                                report($e);
                                Notification::make()->title('Status saved, follow-up processing failed')->warning()->send();
                            }
                        }),

                    Action::make('move_to_registered')
                        ->label('Promote from Waitlist')
                        ->icon('heroicon-o-arrow-right-circle')
                        ->color('success')
                        ->visible(fn ($record): bool => $record->status === 'waitlisted')
                        ->requiresConfirmation()
                        ->modalHeading('Move attendee from waitlist?')
                        ->modalDescription('Promotion follows capacity and approval rules. Confirmation and badges follow payment eligibility.')
                        ->action(function ($record): void {
                            try {
                                $record = app(\App\Services\RegistrationStatusService::class)->transition($record, auth()->user(), 'waitlisted', 'registered');
                            } catch (\Illuminate\Validation\ValidationException $exception) {
                                Notification::make()->title('Registration not changed')->body($exception->validator->errors()->first())->warning()->send();
                                return;
                            }

                            try {
                                if ($record->status === 'registered') {
                                    \App\Jobs\GeneratePublicRegistrationBadge::dispatch($record->id)->afterCommit();
                                    app(\App\Services\AutomaticCommunicationService::class)->handleRegistration($record->fresh());
                                }
                                Notification::make()->title('Registration status updated')
                                    ->body('Current status: '.str_replace('_', ' ', $record->status).'. Confirmation and badge release follow payment eligibility.')
                                    ->success()->send();
                            } catch (Throwable $e) {
                                report($e);
                                Notification::make()->title('Status saved, follow-up processing failed')->warning()->send();
                            }
                        }),

                    Action::make('registration_payment_link')
                        ->label('Registration Payment Link')
                        ->icon('heroicon-o-credit-card')
                        ->color('info')
                        ->visible(fn ($record): bool => app(\App\Services\RegistrationPaymentFollowUp::class)->allows($record, auth()->user()))
                        ->url(fn ($record): string => app(\App\Services\RegistrationPaymentFollowUp::class)->url($record, auth()->user()))
                        ->openUrlInNewTab(),

                    Action::make('reject_registration')
                        ->label('Reject Registration')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn ($record): bool => in_array($record->status, [
                            'pending_approval',
                            'registered',
                            'waitlisted',
                        ], true))
                        ->requiresConfirmation()
                        ->modalHeading('Reject registration?')
                        ->modalDescription('This attendee will be marked as rejected.')
                        ->action(function ($record): void {
                            try {
                                $record = app(\App\Services\RegistrationStatusService::class)->transition($record, auth()->user(), $record->status, 'rejected');
                            } catch (\Illuminate\Validation\ValidationException $exception) {
                                Notification::make()->title('Registration not changed')->body($exception->validator->errors()->first())->warning()->send();
                                return;
                            }

                            Notification::make()
                                ->title('Registration rejected')
                                ->body($record->full_name . ' has been marked as rejected.')
                                ->success()
                                ->send();
                        }),

                    Action::make('resend_badge')
                        ->label('Resend Badge')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('info')
                        ->visible(
                            fn ($record): bool =>
                                ! (auth()->user()?->isTicketOrganizer() ?? false)
                                && AttendeeResource::canManageBadge($record)
                                && app(BadgeDeliveryService::class)
                                    ->availableChannels($record) !== []
                                && in_array(
                                    $record->status,
                                    [
                                        'registered',
                                        'confirmed',
                                        'checked_in',
                                        'approved',
                                    ],
                                    true
                                )
                        )
                        ->form([
                            Select::make('channel')
                                ->label('Send through')
                                ->options(
                                    fn ($record): array =>
                                        app(BadgeDeliveryService::class)
                                            ->availableChannels($record)
                                )
                                ->required()
                                ->native(false)
                                ->helperText(
                                    'Only channels with valid attendee contact details are shown.'
                                ),
                        ])
                        ->requiresConfirmation()
                        ->modalHeading('Resend attendee badge?')
                        ->modalDescription(
                            'The existing badge and QR code will be reused. The message will be queued for delivery.'
                        )
                        ->modalSubmitActionLabel('Queue Badge')
                        ->action(function ($record, array $data, Action $action): void {
                            $record = $record->fresh(['event']);
                            abort_unless(
                                $record !== null
                                && (int) $record->event_id === (int) $this->getOwnerRecord()->getKey()
                                && AttendeeResource::canManageBadge($record),
                                403
                            );
                            abort_unless(! (auth()->user()?->isTicketOrganizer() ?? false), 403);

                            try {
                                $log = app(
                                    BadgeDeliveryService::class
                                )->resend(
                                    $record,
                                    (string) $data['channel']
                                );

                                Notification::make()
                                    ->title('Badge queued for delivery')
                                    ->body(
                                        'Channel: '
                                        . strtoupper($log->channel)
                                        . '. The attendee QR code was not changed.'
                                    )
                                    ->success()
                                    ->send();
                            } catch (Throwable $e) {
                                report($e);

                                Notification::make()
                                    ->title('Badge resend failed')
                                    ->body(
                                        $e instanceof \App\Exceptions\BadgeDeliveryException
                                        || $e instanceof \App\Exceptions\BadgeResendConflictException
                                            ? $e->getMessage()
                                            : 'Unable to queue badge delivery. Please try again or contact your administrator.'
                                    )
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),

                    Action::make('generate_badge')
                        ->label(fn ($record): string => filled($record->badge_path) ? 'Regenerate Badge' : 'Generate Badge')
                        ->icon('heroicon-o-identification')
                        ->color(fn ($record): string => filled($record->badge_path) ? 'warning' : 'success')
                        ->visible(fn ($record): bool => in_array($record->status, [
                            'registered',
                            'confirmed',
                            'checked_in',
                            'approved',
                        ], true))
                        ->requiresConfirmation(fn ($record): bool => filled($record->badge_path))
                        ->modalHeading('Generate Badge')
                        ->modalDescription('This will generate a badge for this attendee. If a badge already exists, it will be replaced.')
                        ->action(function ($record): void {
                            $record = $record->fresh(['event']);
                            abort_unless(
                                $record !== null
                                && (int) $record->event_id === (int) $this->getOwnerRecord()->getKey()
                                && AttendeeResource::canManageBadge($record),
                                403
                            );

                            if (! app(\App\Services\RegistrationCommunicationEligibility::class)->allows($record)) {
                                Notification::make()
                                    ->title('Badge generation unavailable')
                                    ->body('Registration must be approved and required payment completed before badge generation.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            try {
                                app(BadgeGenerationService::class)->generateForAttendee(
                                    $record->fresh(['event', 'category', 'badgeType', 'qrToken'])
                                );

                                Notification::make()
                                    ->title('Badge generated successfully')
                                    ->body('Badge has been generated for ' . $record->full_name . '.')
                                    ->success()
                                    ->send();
                            } catch (Throwable $e) {
                                report($e);

                                Notification::make()
                                    ->title('Badge generation failed')
                                    ->body('Unable to generate the badge. Please try again or contact your administrator.')
                                    ->danger()
                                    ->send();
                            }
                        }),

                    Action::make('view_badge')
                        ->label('View Badge')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->url(fn ($record): ?string => $record->badgeUrl())
                        ->openUrlInNewTab(),

                    Action::make('download_badge')
                        ->label('Download Badge')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('primary')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->url(fn ($record): ?string => $record->badgeUrl())
                        ->openUrlInNewTab(),

                    Action::make('mark_badge_printed')
                        ->label('Mark Printed')
                        ->icon('heroicon-o-printer')
                        ->color('gray')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->action(function ($record): void {
                            $record = $record->fresh(['event']);

                            abort_unless(
                                $record !== null
                                && (int) $record->event_id === (int) $this->getOwnerRecord()->getKey(),
                                403
                            );

                            if (! self::markBadgePrinted($record)) {
                                Notification::make()
                                    ->title('Badge not marked as printed')
                                    ->body('An eligible, available badge is required.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->title('Badge marked as printed')
                                ->success()
                                ->send();
                        }),

                    Action::make('view_qr_code')
                        ->label('View QR')
                        ->icon('heroicon-o-qr-code')
                        ->color('primary')
                        ->visible(
                            fn ($record): bool =>
                                AttendeeResource::canViewQrCode(
                                    $record
                                )
                        )
                        ->url(
                            fn ($record): string =>
                                AttendeeResource::getUrl(
                                    'qr-code',
                                    ['record' => $record]
                                )
                        ),

                    EditAction::make()
                        ->visible(
                            fn ($record): bool =>
                                AttendeeResource::canEdit($record)
                        ),

                    DeleteAction::make()
                        ->visible(
                            fn ($record): bool =>
                                AttendeeResource::canDelete($record)
                        ),
                ])
                    ->label('Actions')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->button()
                    ->color('gray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_registrations')
                        ->label('Approve Registrations')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Approve selected registrations?')
                        ->modalDescription('Selected pending attendees will be approved. Badges will be generated where possible.')
                        ->action(function (Collection $records): void {
                            $transitionSkipped = 0;
                            $approved = 0;
                            $badgesGenerated = 0;
                            $badgeFailed = 0;

                            foreach ($records as $record) {
                                if ($record->status !== 'pending_approval') {
                                    continue;
                                }

                                try {
                                    $record = app(\App\Services\RegistrationStatusService::class)->transition($record, auth()->user(), 'pending_approval', 'registered');
                                } catch (\Illuminate\Validation\ValidationException $exception) {
                                    $transitionSkipped++;
                                    continue;
                                }

                                $approved++;

                                try {
                                    if ($record->status === 'registered') {
                                        \App\Jobs\GeneratePublicRegistrationBadge::dispatch($record->id)->afterCommit();
                                        app(\App\Services\AutomaticCommunicationService::class)->handleRegistration($record->fresh());
                                        $badgesGenerated++;
                                    }
                                } catch (Throwable $e) {
                                    report($e);
                                    $badgeFailed++;
                                }
                            }

                            self::sendBulkResultNotification(
                                title: 'Registrations approved',
                                body: "Approved: {$approved}. Follow-up requested: {$badgesGenerated}. Follow-up failed: {$badgeFailed}.",
                                failed: $badgeFailed
                            );
                            if ($transitionSkipped > 0) {
                                Notification::make()->title('Registrations skipped')->body("{$transitionSkipped} selected records could not be changed because their status or capacity no longer permits it.")->warning()->send();
                            }
                        }),

                    BulkAction::make('move_waitlist_to_registered')
                        ->label('Promote Waitlisted Attendees')
                        ->icon('heroicon-o-arrow-right-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Move selected waitlisted attendees?')
                        ->modalDescription('Selected attendees will be promoted according to capacity and approval rules.')
                        ->action(function (Collection $records): void {
                            $transitionSkipped = 0;
                            $moved = 0;
                            $badgesGenerated = 0;
                            $badgeFailed = 0;

                            foreach ($records as $record) {
                                if ($record->status !== 'waitlisted') {
                                    continue;
                                }

                                try {
                                    $record = app(\App\Services\RegistrationStatusService::class)->transition($record, auth()->user(), 'waitlisted', 'registered');
                                } catch (\Illuminate\Validation\ValidationException $exception) {
                                    $transitionSkipped++;
                                    continue;
                                }

                                $moved++;

                                try {
                                    if ($record->status === 'registered') {
                                        \App\Jobs\GeneratePublicRegistrationBadge::dispatch($record->id)->afterCommit();
                                        app(\App\Services\AutomaticCommunicationService::class)->handleRegistration($record->fresh());
                                        $badgesGenerated++;
                                    }
                                } catch (Throwable $e) {
                                    report($e);
                                    $badgeFailed++;
                                }
                            }

                            self::sendBulkResultNotification(
                                title: 'Waitlisted attendees moved',
                                body: "Moved: {$moved}. Follow-up requested: {$badgesGenerated}. Follow-up failed: {$badgeFailed}.",
                                failed: $badgeFailed
                            );
                            if ($transitionSkipped > 0) {
                                Notification::make()->title('Registrations skipped')->body("{$transitionSkipped} selected records could not be changed because their status or capacity no longer permits it.")->warning()->send();
                            }
                        }),

                    BulkAction::make('reject_registrations')
                        ->label('Reject Registrations')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Reject selected registrations?')
                        ->modalDescription('Selected attendees will be marked as rejected.')
                        ->action(function (Collection $records): void {
                            $transitionSkipped = 0;
                            $rejected = 0;

                            foreach ($records as $record) {
                                if (! in_array($record->status, [
                                    'pending_approval',
                                    'registered',
                                    'waitlisted',
                                ], true)) {
                                    continue;
                                }

                                try {
                                    $record = app(\App\Services\RegistrationStatusService::class)->transition($record, auth()->user(), $record->status, 'rejected');
                                } catch (\Illuminate\Validation\ValidationException $exception) {
                                    $transitionSkipped++;
                                    continue;
                                }

                                $rejected++;
                            }

                            Notification::make()
                                ->title('Registrations rejected')
                                ->body($rejected . ' attendee(s) rejected.')
                                ->success()
                                ->send();
                            if ($transitionSkipped > 0) {
                                Notification::make()->title('Registrations skipped')->body("{$transitionSkipped} selected records could not be changed because their status or capacity no longer permits it.")->warning()->send();
                            }
                        }),

                    BulkAction::make('resend_badges')
                        ->label('Resend Badges')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('info')
                        ->form([
                            Select::make('channel')
                                ->label('Send through')
                                ->options([
                                    'whatsapp' => 'WhatsApp',
                                    'email' => 'Email',
                                    'sms' => 'SMS',
                                ])
                                ->required()
                                ->native(false),
                        ])
                        ->requiresConfirmation()
                        ->modalHeading('Resend selected badges?')
                        ->modalDescription(
                            'Each attendee will be queued separately. Existing badges and QR codes will be reused.'
                        )
                        ->modalSubmitActionLabel('Queue Badges')
                        ->action(function (
                            Collection $records,
                            array $data
                        ): void {
                            abort_unless(
                                ! (auth()->user()?->isTicketOrganizer() ?? false),
                                403
                            );

                            $records = $records->map(function ($record) {
                                $fresh = $record->fresh(['event.paymentSetting']);

                                abort_unless(
                                    $fresh !== null
                                    && (int) $fresh->event_id === (int) $this->getOwnerRecord()->getKey()
                                    && AttendeeResource::canManageBadge($fresh),
                                    403
                                );

                                return $fresh;
                            });

                            $queued = 0;
                            $failed = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                if (
                                    ! in_array(
                                        $record->status,
                                        [
                                            'registered',
                                            'confirmed',
                                            'checked_in',
                                            'approved',
                                        ],
                                        true
                                    )
                                ) {
                                    $skipped++;

                                    continue;
                                }

                                try {
                                    $availableChannels =
                                        app(BadgeDeliveryService::class)
                                            ->availableChannels($record);

                                    if (
                                        ! array_key_exists(
                                            (string) $data['channel'],
                                            $availableChannels
                                        )
                                    ) {
                                        $skipped++;

                                        continue;
                                    }

                                    app(BadgeDeliveryService::class)
                                        ->resend(
                                            $record,
                                            (string) $data['channel']
                                        );

                                    $queued++;
                                } catch (Throwable $e) {
                                    report($e);
                                    $failed++;
                                }
                            }

                            self::sendBulkResultNotification(
                                title: 'Badge resend queued',
                                body:
                                    "Queued: {$queued}. Failed: {$failed}. Skipped: {$skipped}.",
                                failed: $failed,
                                skipped: $skipped
                            );
                        }),

                    BulkAction::make('generate_badges')
                        ->label('Generate / Regenerate Badges')
                        ->icon('heroicon-o-identification')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Generate Badges')
                        ->modalDescription('This will generate or regenerate badges for all selected registered/confirmed attendees.')
                        ->action(function (Collection $records): void {
                            $records = $records->map(function ($record) {
                                $fresh = $record->fresh(['event.paymentSetting']);

                                abort_unless(
                                    $fresh !== null
                                    && (int) $fresh->event_id === (int) $this->getOwnerRecord()->getKey()
                                    && AttendeeResource::canManageBadge($fresh),
                                    403
                                );

                                return $fresh;
                            });

                            $generated = 0;
                            $failed = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                if (! in_array($record->status, [
                                    'registered',
                                    'confirmed',
                                    'checked_in',
                                    'approved',
                                ], true)) {
                                    $skipped++;
                                    continue;
                                }

                                if (! app(\App\Services\RegistrationCommunicationEligibility::class)->allows($record)) {
                                    $skipped++;
                                    continue;
                                }

                                try {
                                    app(BadgeGenerationService::class)->generateForAttendee(
                                        $record->fresh(['event', 'category', 'badgeType', 'qrToken'])
                                    );

                                    $generated++;
                                } catch (Throwable $e) {
                                    $failed++;
                                    self::markBadgeFailed($record);
                                }
                            }

                            self::sendBulkResultNotification(
                                title: 'Badge generation completed',
                                body: "Generated: {$generated}. Failed: {$failed}. Skipped: {$skipped}.",
                                failed: $failed,
                                skipped: $skipped
                            );
                        }),

                    BulkAction::make('mark_badges_printed')
                        ->label('Mark Badges Printed')
                        ->icon('heroicon-o-printer')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $records = $records->map(function ($record) {
                                $fresh = $record->fresh(['event.paymentSetting']);

                                abort_unless(
                                    $fresh !== null
                                    && (int) $fresh->event_id === (int) $this->getOwnerRecord()->getKey()
                                    && AttendeeResource::canManageBadge($fresh),
                                    403
                                );

                                return $fresh;
                            });

                            $updated = 0;

                            foreach ($records as $record) {
                                if (self::markBadgePrinted($record)) {
                                    $updated++;
                                }
                            }

                            $skipped = $records->count() - $updated;

                            self::sendBulkResultNotification(
                                title: $updated > 0
                                    ? 'Badge printing status updated'
                                    : 'No badges marked as printed',
                                body: "Updated: {$updated}. Skipped: {$skipped}.",
                                skipped: $skipped > 0 ? $skipped : ($updated === 0 ? 1 : 0)
                            );
                        }),

                    DeleteBulkAction::make()
                        ->visible(
                            fn (): bool =>
                                AttendeeResource::canDeleteAny()
                        ),
                ]),
            ])
            ->modifyQueryUsing(
                fn ($query) => $query->with([
                    'event.organization',
                    'event.paymentSetting',
                    'category',
                    'badgeType',
                    'eventDays',
                    'merchandiseSelections',
                ])
            )
            ->defaultSort('created_at', 'desc');
    }

    protected static function markBadgePrinted($record): bool
    {
        $record = $record->fresh(['event']);
        abort_unless($record !== null && AttendeeResource::canManageBadge($record), 403);

        abort_unless(
            $record->event?->canManageBadgesBy(auth()->user()),
            403
        );

        if (! app(\App\Services\RegistrationCommunicationEligibility::class)->allows($record)
            || ! $record->badgeSvgExists()) {
            return false;
        }

        $data = [];

        if (DbSchema::hasColumn('attendees', 'badge_status')) {
            $data['badge_status'] = 'printed';
        }

        if (DbSchema::hasColumn('attendees', 'badge_printed_at')) {
            $data['badge_printed_at'] = now();
        }

        if ($data === []) {
            return false;
        }

        return $record->forceFill($data)->save();
    }

    protected static function markBadgeFailed($record): void
    {
        if (! DbSchema::hasColumn('attendees', 'badge_status')) {
            return;
        }

        $record->fresh()->forceFill([
            'badge_status' => 'failed',
        ])->save();
    }

    protected static function sendBulkResultNotification(string $title, string $body, int $failed = 0, int $skipped = 0): void
    {
        $notification = Notification::make()
            ->title($title)
            ->body($body);

        if ($failed > 0 || $skipped > 0) {
            $notification->warning();
        } else {
            $notification->success();
        }

        $notification->send();
    }
}