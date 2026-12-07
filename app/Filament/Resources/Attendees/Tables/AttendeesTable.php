<?php

namespace App\Filament\Resources\Attendees\Tables;

use App\Exports\AttendeesExport;
use App\Filament\Pages\BadgePrintStation;
use App\Filament\Resources\Attendees\AttendeeResource;
use App\Services\BadgeDeliveryService;
use App\Services\BadgeGenerationService;
use App\Services\QrTokenService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;
use ZipArchive;

class AttendeesTable
{
    public static function configure(Table $table): Table
    {
        $attendeeColumns = array_fill_keys(Schema::getColumnListing('attendees'), true);

        $badgeAvailability = new \App\Support\AttendeeBadgeAvailability(
            app(\App\Services\RegistrationCommunicationEligibility::class),
        );

        return $table
            ->columns([
                TextColumn::make('full_name')
                    ->label('Attendee')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('badge_number')
                    ->label('Badge No.')
                    ->searchable()
                    ->copyable()
                    ->sortable()
                    ->badge()
                    ->color('primary'),

                TextColumn::make('badge_status')
                    ->label('Badge')
                    ->badge()
                    ->default('pending')
                    ->color(fn (?string $state): string => match ($state) {
                        'generating' => 'warning',
                        'generated' => 'success',
                        'failed' => 'danger',
                        'printed' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'generating' => 'Generating',
                        'generated' => 'Generated',
                        'failed' => 'Failed',
                        'printed' => 'Printed',
                        default => 'Pending',
                    })
                    ->visible(fn (): bool => isset($attendeeColumns['badge_status']))
                    ->sortable(),

                IconColumn::make('badge_path')
                    ->label('Badge File')
                    ->boolean()
                    ->getStateUsing(fn ($record): bool => filled($record->badge_path))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('event_sequence')
                    ->label('Seq.')
                    ->sortable()
                    ->visible(fn (): bool => isset($attendeeColumns['event_sequence']))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('event.event_code')
                    ->label('Event Code')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('event.name')
                    ->label('Event')
                    ->searchable()
                    ->sortable()
                    ->limit(28),

                TextColumn::make('category.name')
                    ->label('Category')
                    ->badge()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('registered_days')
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

                TextColumn::make('badgeType.name')
                    ->label('Badge Type')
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

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable()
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

                TextColumn::make('badge_generated_at')
                    ->label('Badge Generated')
                    ->dateTime()
                    ->sortable()
                    ->visible(fn (): bool => isset($attendeeColumns['badge_generated_at']))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('badge_printed_at')
                    ->label('Badge Printed')
                    ->dateTime()
                    ->sortable()
                    ->visible(fn (): bool => isset($attendeeColumns['badge_printed_at']))
                    ->toggleable(isToggledHiddenByDefault: true),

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
                SelectFilter::make('event')
                    ->visible(fn ($livewire): bool => ($livewire->workspaceEventId ?? null) === null)
                    ->relationship('event', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('category')
                    ->relationship('category', 'name', fn ($query, $livewire) => $query->when(($livewire->workspaceEventId ?? null) !== null, fn ($q) => $q->where('event_id', $livewire->workspaceEventId)))
                    ->searchable()
                    ->preload(),

                SelectFilter::make('event_day')
                    ->label('Registered Day')
                    ->relationship('eventDays', 'name', fn ($query, $livewire) => $query->when(($livewire->workspaceEventId ?? null) !== null, fn ($q) => $q->where('event_id', $livewire->workspaceEventId)))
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

                SelectFilter::make('badge_type')
                    ->relationship('badgeType', 'name', fn ($query, $livewire) => $query->when(($livewire->workspaceEventId ?? null) !== null, fn ($q) => $q->where('event_id', $livewire->workspaceEventId)))
                    ->searchable()
                    ->preload(),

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
            ->recordActions([
                ActionGroup::make([
                    Action::make('view_attendee')
                        ->label('View Attendee')
                        ->icon('heroicon-o-user')
                        ->color('gray')
                        ->url(
                            fn ($record, $livewire): string =>
                                AttendeeResource::getUrl(
                                    'view',
                                    ['record' => $record] + (($livewire->workspaceEventId ?? null) === null ? [] : ['event_id' => $livewire->workspaceEventId])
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
                                    'event_id' => $record->event_id,
                                ])
                        ),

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

                    Action::make('view_badge')
                        ->label('View Badge')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->url(fn ($record): string => self::badgeUrl($record))
                        ->openUrlInNewTab(),

                    Action::make('copy_badge_link')
                        ->label('Copy Badge Link')
                        ->icon('heroicon-o-link')
                        ->color('primary')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->extraAttributes(fn ($record) => [
                            'x-on:click' => 'navigator.clipboard.writeText(' . Js::from(self::badgeUrl($record)) . ')',
                        ])
                        ->action(function ($record): void {
                            Notification::make()
                                ->title('Badge link copied')
                                ->body(self::badgeUrl($record))
                                ->success()
                                ->send();
                        }),

                    Action::make('download_badge')
                        ->label('Download Badge')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('primary')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->action(function ($record, $livewire) {
                            $record = $record->fresh(['event']);

                            abort_unless(
                                $record !== null
                                && AttendeeResource::canManageBadge($record)
                                && (
                                    ($livewire->workspaceEventId ?? null) === null
                                    || (int) $record->event_id === (int) $livewire->workspaceEventId
                                ),
                                403
                            );

                            abort_unless(AttendeeResource::canManageBadge($record) && self::badgeExists($record), 403);
                            return response()->download(
                                \App\Services\BadgeStorage::diskFor($record->badge_path)->path($record->badge_path),
                                str($record->full_name)->slug() . '-badge.' . pathinfo($record->badge_path, PATHINFO_EXTENSION)
                            );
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
                        ->action(function ($record, array $data, Action $action, $livewire): void {
                            $record = $record->fresh(['event']);

                            abort_unless(
                                $record !== null
                                && AttendeeResource::canManageBadge($record)
                                && (
                                    ($livewire->workspaceEventId ?? null) === null
                                    || (int) $record->event_id === (int) $livewire->workspaceEventId
                                ),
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
                        ->label(fn ($record): string => $badgeAvailability->forDisplay($record) ? 'Regenerate Badge' : 'Generate Badge')
                        ->icon('heroicon-o-identification')
                        ->color(fn ($record): string => $badgeAvailability->forDisplay($record) ? 'warning' : 'success')
                        ->visible(fn ($record): bool => in_array($record->status, [
                            'registered',
                            'confirmed',
                            'checked_in',
                            'approved',
                        ], true))
                        ->requiresConfirmation(fn ($record): bool => self::badgeExists($record))
                        ->modalHeading(fn ($record): string => self::badgeExists($record) ? 'Regenerate badge?' : 'Generate badge?')
                        ->modalDescription('This will generate a badge using the latest saved badge template design.')
                        ->modalSubmitActionLabel('Generate')
                        ->action(function ($record, $livewire): void {
                            $record = $record->fresh(['event']);

                            abort_unless(
                                $record !== null
                                && AttendeeResource::canManageBadge($record)
                                && (
                                    ($livewire->workspaceEventId ?? null) === null
                                    || (int) $record->event_id === (int) $livewire->workspaceEventId
                                ),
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
                                self::generateBadgeForRecord($record);

                                Notification::make()
                                    ->title('Badge generated')
                                    ->body('Badge has been generated for ' . $record->full_name . '.')
                                    ->success()
                                    ->send();
                            } catch (Throwable $e) {
                                report($e);
                                self::markBadgeFailed($record);

                                Notification::make()
                                    ->title('Badge generation failed')
                                    ->body('Unable to generate the badge. Please try again or contact your system administrator.')
                                    ->danger()
                                    ->send();
                            }
                        }),

                    Action::make('mark_badge_printed')
                        ->label('Mark Printed')
                        ->icon('heroicon-o-printer')
                        ->color('gray')
                        ->visible(fn ($record): bool => $badgeAvailability->forDisplay($record))
                        ->requiresConfirmation()
                        ->modalHeading('Mark badge as printed?')
                        ->action(function ($record, $livewire): void {
                            $record = $record->fresh(['event']);

                            abort_unless(
                                $record !== null
                                && AttendeeResource::canManageBadge($record)
                                && (
                                    ($livewire->workspaceEventId ?? null) === null
                                    || (int) $record->event_id === (int) $livewire->workspaceEventId
                                ),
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
                        ->modalDescription('This attendee will be marked as rejected. Their badge will not be released.')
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
                            fn ($record, $livewire): string =>
                                AttendeeResource::getUrl(
                                    'qr-code',
                                    ['record' => $record] + (($livewire->workspaceEventId ?? null) === null ? [] : ['event_id' => $livewire->workspaceEventId])
                                )
                        ),

                    EditAction::make()
                        ->url(fn ($record, $livewire): string => AttendeeResource::getUrl('edit', ['record' => $record] + (($livewire->workspaceEventId ?? null) === null ? [] : ['event_id' => $livewire->workspaceEventId])))
                        ->visible(
                            fn ($record): bool =>
                                AttendeeResource::canEdit($record)
                        ),
                ])
                    ->label('Actions')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('sm')
                    ->color('gray')
                    ->button(),
            ])
            ->toolbarActions([
                Action::make('export_all_attendees')
                    ->label('Export All')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('primary')
                    ->action(function ($livewire) {
                        return Excel::download(
                            new AttendeesExport(null, $livewire->workspaceEventId ?? null),
                            'all-attendees-' . now()->format('Y-m-d-His') . '.xlsx'
                        );
                    }),

                Action::make('export_checked_in_attendees')
                    ->label('Export Checked-In')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->action(function ($livewire) {
                        return Excel::download(
                            new AttendeesExport('checked_in', $livewire->workspaceEventId ?? null),
                            'checked-in-attendees-' . now()->format('Y-m-d-His') . '.xlsx'
                        );
                    }),

                Action::make('export_not_checked_in_attendees')
                    ->label('Export Not Checked-In')
                    ->icon('heroicon-o-x-circle')
                    ->color('warning')
                    ->action(function ($livewire) {
                        return Excel::download(
                            new AttendeesExport('not_checked_in', $livewire->workspaceEventId ?? null),
                            'not-checked-in-attendees-' . now()->format('Y-m-d-His') . '.xlsx'
                        );
                    }),

                BulkActionGroup::make([
                    BulkAction::make('approve_registrations')
                        ->label('Approve Registrations')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Approve selected registrations?')
                        ->modalDescription('Selected pending attendees will be approved. Badges will be generated where possible.')
                        ->action(function (Collection $records, $livewire): void {
                            abort_unless(($livewire->workspaceEventId ?? null) === null || $records->every(fn ($record) => (int) $record->event_id === $livewire->workspaceEventId), 403);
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
                        ->action(function (Collection $records, $livewire): void {
                            abort_unless(($livewire->workspaceEventId ?? null) === null || $records->every(fn ($record) => (int) $record->event_id === $livewire->workspaceEventId), 403);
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
                        ->action(function (Collection $records, $livewire): void {
                            abort_unless(($livewire->workspaceEventId ?? null) === null || $records->every(fn ($record) => (int) $record->event_id === $livewire->workspaceEventId), 403);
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

                    BulkAction::make('generate_badges')
                        ->label('Generate / Regenerate Badges')
                        ->icon('heroicon-o-identification')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Generate badges?')
                        ->modalDescription('This will generate or regenerate badges for all selected registered/confirmed attendees.')
                        ->action(function (Collection $records, $livewire): void {
                            $records = $records->map(function ($record) {
                                $fresh = $record->fresh(['event.paymentSetting']);

                                abort_unless(
                                    $fresh !== null
                                    && AttendeeResource::canManageBadge($fresh),
                                    403
                                );

                                return $fresh;
                            });

                            abort_unless(($livewire->workspaceEventId ?? null) === null || $records->every(fn ($record) => (int) $record->event_id === $livewire->workspaceEventId), 403);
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
                                    self::generateBadgeForRecord($record);
                                    $generated++;
                                } catch (Throwable $e) {
                                    report($e);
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


                    BulkAction::make('download_qr_codes')
                        ->label('Download QR Codes')
                        ->icon('heroicon-o-qr-code')
                        ->color('primary')
                        ->form([
                            Select::make('format')
                                ->label('Choose Download Format')
                                ->options([
                                    'png' => 'PNG - Recommended',
                                    'svg' => 'SVG - High Quality / Printing',
                                ])
                                ->default('png')
                                ->required()
                                ->native(false),
                        ])
                        ->modalHeading('Download QR Codes')
                        ->modalDescription(
                            'QR codes for all selected attendees will be packaged into a ZIP file.'
                        )
                        ->modalSubmitActionLabel('Download ZIP')
                        ->modalCancelActionLabel('Cancel')
                        ->action(function (Collection $records, array $data, $livewire) {
                            abort_unless(($livewire->workspaceEventId ?? null) === null || $records->every(fn ($record) => (int) $record->event_id === $livewire->workspaceEventId), 403);
                            if ($records->isEmpty()) {
                                Notification::make()
                                    ->title('No attendees selected')
                                    ->warning()
                                    ->send();

                                return null;
                            }

                            $format = strtolower($data['format'] ?? 'png');

                            if (! in_array($format, ['png', 'svg'], true)) {
                                Notification::make()
                                    ->title('Invalid QR format')
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            $temporaryDirectory = storage_path(
                                'app/tmp/qr-downloads'
                            );

                            if (! is_dir($temporaryDirectory)) {
                                mkdir(
                                    $temporaryDirectory,
                                    0755,
                                    true
                                );
                            }

                            $zipName = sprintf(
                                'attendee-qr-codes-%s-%s.zip',
                                now()->format('Y-m-d-His'),
                                Str::lower(Str::random(6))
                            );

                            $zipPath = $temporaryDirectory
                                . DIRECTORY_SEPARATOR
                                . $zipName;

                            $zip = new ZipArchive();

                            $result = $zip->open(
                                $zipPath,
                                ZipArchive::CREATE | ZipArchive::OVERWRITE
                            );

                            if ($result !== true) {
                                Notification::make()
                                    ->title('Unable to create QR ZIP file')
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            $generated = 0;
                            $failed = 0;

                            foreach ($records as $attendee) {
                                try {
                                    $token = app(
                                        QrTokenService::class
                                    )->getTokenForAttendee(
                                        $attendee
                                    );

                                    $checkInUrl = route(
                                        'qr.check-in',
                                        [
                                            'token' => $token,
                                        ]
                                    );

                                    $badgeNumber = filled($attendee->badge_number)
                                        ? Str::slug($attendee->badge_number)
                                        : 'attendee-' . $attendee->id;

                                    $attendeeName = Str::slug(
                                        $attendee->full_name ?: 'attendee'
                                    );

                                    $fileName = sprintf(
                                        '%s-%s-%s-qr.%s',
                                        $badgeNumber,
                                        $attendeeName,
                                        $attendee->id,
                                        $format
                                    );

                                    if ($format === 'svg') {
                                        $qrContent = QrCode::format('svg')
                                            ->size(1000)
                                            ->margin(1)
                                            ->errorCorrection('H')
                                            ->generate($checkInUrl);

                                        $zip->addFromString(
                                            $fileName,
                                            (string) $qrContent
                                        );

                                        $generated++;

                                        continue;
                                    }

                                    $qrContent = QrCode::format('png')
                                        ->size(1000)
                                        ->margin(1)
                                        ->errorCorrection('H')
                                        ->generate($checkInUrl);

                                    $zip->addFromString(
                                        $fileName,
                                        $qrContent
                                    );

                                    $generated++;
                                } catch (Throwable $e) {
                                    report($e);
                                    $failed++;
                                }
                            }

                            $zip->close();

                            if ($generated === 0) {
                                if (file_exists($zipPath)) {
                                    unlink($zipPath);
                                }

                                Notification::make()
                                    ->title('QR generation failed')
                                    ->body(
                                        'No QR codes could be generated for the selected attendees.'
                                    )
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            if ($failed > 0) {
                                Notification::make()
                                    ->title('QR ZIP prepared')
                                    ->body(
                                        "Generated: {$generated}. Failed: {$failed}."
                                    )
                                    ->warning()
                                    ->send();
                            }

                            return response()->streamDownload(
                                function () use ($zipPath): void {
                                    $handle = fopen($zipPath, 'rb');

                                    if ($handle !== false) {
                                        fpassthru($handle);
                                        fclose($handle);
                                    }

                                    if (file_exists($zipPath)) {
                                        unlink($zipPath);
                                    }
                                },
                                $zipName,
                                [
                                    'Content-Type' => 'application/zip',
                                    'Cache-Control' => 'no-store, no-cache',
                                ]
                            );
                        }),

                    BulkAction::make('mark_badges_printed')
                        ->label('Mark Badges Printed')
                        ->icon('heroicon-o-printer')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->modalHeading('Mark selected badges as printed?')
                        ->action(function (Collection $records, $livewire): void {
                            $records = $records->map(function ($record) {
                                $fresh = $record->fresh(['event.paymentSetting']);

                                abort_unless(
                                    $fresh !== null
                                    && AttendeeResource::canManageBadge($fresh),
                                    403
                                );

                                return $fresh;
                            });

                            abort_unless(($livewire->workspaceEventId ?? null) === null || $records->every(fn ($record) => (int) $record->event_id === $livewire->workspaceEventId), 403);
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
            ->defaultSort('created_at', 'desc');
    }

    protected static function badgeExists($record): bool
    {
        return app(\App\Services\RegistrationCommunicationEligibility::class)->allows($record) && $record->badgeSvgExists();
    }

    protected static function badgeUrl($record): string
    {
        return $record->badgeUrl() ?? '';
    }

    protected static function generateBadgeForRecord($record): void
    {
        if (Schema::hasColumn('attendees', 'badge_status')) {
            $record->forceFill([
                'badge_status' => 'generating',
            ])->save();
        }

        app(BadgeGenerationService::class)->generateForAttendee(
            $record->fresh(['event', 'category', 'badgeType', 'qrToken'])
        );

        $data = [];

        if (Schema::hasColumn('attendees', 'badge_status')) {
            $data['badge_status'] = 'generated';
        }

        if (Schema::hasColumn('attendees', 'badge_generated_at')) {
            $data['badge_generated_at'] = now();
        }

        if ($data !== []) {
            $record->fresh()->forceFill($data)->save();
        }
    }

    protected static function markBadgeFailed($record): void
    {
        if (! Schema::hasColumn('attendees', 'badge_status')) {
            return;
        }

        $record->fresh()->forceFill([
            'badge_status' => 'failed',
        ])->save();
    }

    protected static function markBadgePrinted($record): bool
    {
        $record = $record->fresh(['event']);
        abort_unless($record !== null && AttendeeResource::canManageBadge($record), 403);

        if (! self::badgeExists($record)) {
            return false;
        }

        $data = [];

        if (Schema::hasColumn('attendees', 'badge_status')) {
            $data['badge_status'] = 'printed';
        }

        if (Schema::hasColumn('attendees', 'badge_printed_at')) {
            $data['badge_printed_at'] = now();
        }

        if ($data === []) {
            return false;
        }

        return $record->forceFill($data)->save();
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