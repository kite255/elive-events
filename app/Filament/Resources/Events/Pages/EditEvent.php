<?php

namespace App\Filament\Resources\Events\Pages;

use Illuminate\Support\Facades\URL;
use Filament\Forms\Components\TextInput;
use App\Models\Event;
use App\Exports\AttendeesExport;
use App\Filament\Pages\AttendanceDashboard;
use App\Filament\Pages\AttendanceReport;
use App\Filament\Pages\BadgePrintStation;
use App\Filament\Pages\CheckInStation;
use App\Filament\Pages\CommunicationCenter;
use App\Filament\Resources\Attendees\AttendeeResource;
use App\Filament\Resources\Events\EventResource;
use App\Jobs\GenerateEventBadgesJob;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema as FormSchema;
use Illuminate\Contracts\Support\Htmlable;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Js;
use Maatwebsite\Excel\Facades\Excel;

class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    protected Width | string | null $maxContentWidth = Width::Full;

    public function getTitle(): string|Htmlable
    {
        $manager = $this->selectedRelationManager();

        return $manager ? $manager::getTitle($this->getRecord(), static::class) : 'Event settings';
    }

    public function getBreadcrumb(): string
    {
        return (string) $this->getTitle();
    }

    public function getSubheading(): ?string
    {
        if ($this->selectedRelationManager() === \App\Filament\Resources\Events\RelationManagers\AttendeeCategoriesRelationManager::class) {
            return 'Manage participant classifications and registration settings.';
        }

        if ($this->selectedRelationManager() === \App\Filament\Resources\Events\RelationManagers\BadgeTypesRelationManager::class) {
            return 'Manage participant badge classifications.';
        }

        if ($this->selectedRelationManager() === \App\Filament\Resources\Events\RelationManagers\RegistrationFieldsRelationManager::class) {
            return 'Manage the information collected during registration.';
        }

        return $this->getRecord()->name;
    }

    protected function selectedRelationManager(): ?string
    {
        if ($this->activeRelationManager === null || $this->activeRelationManager === '') {
            return null;
        }

        // Preserve existing relation URLs and Filament's record-level visibility checks.
        $manager = $this->getRelationManagers()[$this->activeRelationManager] ?? null;
        abort_unless(is_string($manager), 404);

        return $manager;
    }

    public function content(FormSchema $schema): FormSchema
    {
        $manager = $this->selectedRelationManager();

        if ($manager === null) {
            return $schema->components([$this->getFormContentComponent()]);
        }

        return $schema->components([
            Livewire::make($manager, [
                ...$this->getRelationManagerLivewireData(),
                ...$manager::getDefaultProperties(),
            ])->key($manager),
        ]);
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->color('info');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Publication is a separate operation on saved settings.
        if (($data['status'] ?? null) === \App\Models\Event::STATUS_ACTIVE
            && ! $this->getRecord()->isActive()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'data.status' => 'Save your event settings first, then use Publish Event.',
            ]);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        if ($this->selectedRelationManager() !== null) {
            return [];
        }

        return [
            Action::make('share_scanner_link')
                ->label('Share Scanner Link')
                ->icon('heroicon-o-link')
                ->authorize(fn (): bool => $this->getRecord()->canBeManagedBy(auth()->user()))
                ->visible(fn (): bool => $this->getRecord()->status !== Event::STATUS_CANCELLED)
                ->modalHeading('Share Ticket Scanner')
                ->modalDescription('Anyone with this link can check in tickets for this event for 12 hours.')
                ->schema([
                    TextInput::make('url')->label('Scanner link')->readOnly()->copyable(),
                ])
                ->fillForm(fn (): array => [
                    'url' => rtrim(config('app.url'), '/').URL::temporarySignedRoute(
                        'gate.shared-scanner',
                        now()->addHours(12),
                        ['event' => $this->getRecord()->getKey()],
                        absolute: false,
                    ),
                ])
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),

            Action::make('remove_registration_access_code')
                ->label('Remove registration access code')
                ->icon('heroicon-o-lock-open')
                ->color('warning')
                ->visible(fn (): bool => filled($this->getRecord()->registration_access_code_hash))
                ->requiresConfirmation()
                ->modalHeading('Remove registration access restriction?')
                ->modalDescription('Anyone who can access an open public registration page will be able to register without this code. Save other pending edits first.')
                ->action(function (): void {
                    \Illuminate\Support\Facades\DB::transaction(function (): void {
                        $event = \App\Models\Event::query()->lockForUpdate()->findOrFail($this->getRecord()->getKey());
                        abort_unless(EventResource::canEdit($event), 403);
                        $event->registration_access_code_hash = null;
                        $event->save();
                    });

                    Notification::make()->title('Registration access code removed')->success()->send();
                    $this->redirect(EventResource::getUrl('edit', ['record' => $this->getRecord()]));
                }),

            Action::make('publish_event')
                ->label('Publish event')
                ->icon('heroicon-o-globe-alt')
                ->color('info')
                ->visible(fn (): bool => $this->getRecord()->isDraft())
                ->requiresConfirmation()
                ->modalHeading('Publish this event?')
                ->modalDescription('Only saved settings are used. Save any pending edits first. Verify payment checkout and message delivery separately before publishing.')
                ->action(function (): void {
                    $result = \Illuminate\Support\Facades\DB::transaction(function (): array {
                        $event = \App\Models\Event::query()->lockForUpdate()->findOrFail($this->getRecord()->getKey());
                        abort_unless(EventResource::canEdit($event), 403);

                        if (! $event->isDraft()) {
                            return ['Event is no longer a draft. Reload the page.'];
                        }

                        $errors = app(\App\Services\EventPublicationReadiness::class)->blockers($event);

                        if ($errors === []) {
                            $event->status = \App\Models\Event::STATUS_ACTIVE;
                            $event->save();
                        }

                        return $errors;
                    });

                    if ($result !== []) {
                        Notification::make()
                            ->title('Event is not ready to publish')
                            ->body(implode("\n", $result))
                            ->warning()
                            ->persistent()
                            ->send();

                        return;
                    }

                    Notification::make()->title('Event published')->success()->send();
                    $this->redirect(EventResource::getUrl('edit', ['record' => $this->getRecord()]));
                }),

            ActionGroup::make([
                Action::make('registration_status')
                    ->label(fn (): string => $this->getRecord()->isDraft()
                        ? 'Registration not published'
                        : (EventResource::canOpenPublicRegistration($this->getRecord())
                            ? 'Registration Open'
                            : 'Registration Closed'))
                    ->icon(fn (): string => $this->getRecord()->isDraft()
                        ? 'heroicon-o-clock'
                        : (EventResource::canOpenPublicRegistration($this->getRecord())
                            ? 'heroicon-o-check-circle'
                            : 'heroicon-o-x-circle'))
                    ->color(fn (): string => $this->getRecord()->isDraft()
                        ? 'gray'
                        : (EventResource::canOpenPublicRegistration($this->getRecord()) ? 'success' : 'danger'))
                    ->disabled(),

                Action::make('open_registration_page')
                    ->label('Open Registration Page')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('success')
                    ->visible(
                        fn (): bool =>
                            EventResource::canOpenPublicRegistration(
                                $this->getRecord()
                            )
                    )
                    ->url(
                        fn (): string =>
                            EventResource::getPublicRegistrationUrl(
                                $this->getRecord()
                            )
                    )
                    ->openUrlInNewTab(),

                Action::make('preview_registration_page')
                    ->label('Preview Registration Page')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->visible(
                        fn (): bool =>
                            filled($this->getRecord()->slug)
                    )
                    ->url(
                        fn (): string =>
                            EventResource::getPublicRegistrationUrl(
                                $this->getRecord()
                            )
                    )
                    ->openUrlInNewTab(),

                Action::make('copy_registration_link')
                    ->label('Copy Registration Link')
                    ->icon('heroicon-o-clipboard-document')
                    ->color('gray')
                    ->visible(
                        fn (): bool =>
                            filled($this->getRecord()->slug)
                    )
                    ->extraAttributes(
                        fn (): array => [
                            'x-on:click' =>
                                'navigator.clipboard.writeText('
                                . Js::from(
                                    EventResource::getPublicRegistrationUrl(
                                        $this->getRecord()
                                    )
                                )
                                . ')',
                        ]
                    )
                    ->action(function (): void {
                        $url = EventResource::getPublicRegistrationUrl(
                            $this->getRecord()
                        );

                        Notification::make()
                            ->title('Registration link copied')
                            ->body($url)
                            ->success()
                            ->send();
                    }),

                Action::make('show_registration_link')
                    ->label('Show Registration Link')
                    ->icon('heroicon-o-link')
                    ->color('gray')
                    ->visible(
                        fn (): bool =>
                            filled($this->getRecord()->slug)
                    )
                    ->modalHeading('Public Registration Link')
                    ->modalDescription(
                        fn (): string =>
                            EventResource::getPublicRegistrationUrl(
                                $this->getRecord()
                            )
                    )
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('view_attendees')
                    ->label('View Attendees')
                    ->icon('heroicon-o-users')
                    ->color('primary')
                    ->url(
                        fn (): string =>
                            AttendeeResource::getUrl('index', [
                                'tableFilters' => [
                                    'event' => [
                                        'value' =>
                                            $this->getRecord()->id,
                                    ],
                                ],
                            ])
                    ),

                Action::make('add_attendee')
                    ->label('Add Attendee')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->visible(
                        fn (): bool =>
                            AttendeeResource::canCreate()
                    )
                    ->url(
                        fn (): string =>
                            AttendeeResource::getUrl('create', [
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),

                Action::make('import_attendees')
                    ->label('Import Attendees')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('primary')
                    ->visible(
                        fn (): bool =>
                            AttendeeResource::canImport()
                    )
                    ->url(
                        fn (): string =>
                            AttendeeResource::getUrl('import', [
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),

                Action::make('badge_print_station')
                    ->label('Badge Print Station')
                    ->icon('heroicon-o-printer')
                    ->color('primary')
                    ->visible(
                        fn (): bool =>
                            ! (auth()->user()?->isTicketOrganizer() ?? false)
                    )
                    ->url(
                        fn (): string =>
                            BadgePrintStation::getUrl([
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),

                Action::make('generate_all_badges')
                    ->label('Generate All Badges')
                    ->icon('heroicon-o-identification')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Generate all badges?')
                    ->modalDescription(
                        'This will regenerate badges for every eligible attendee in this event using the current badge template design.'
                    )
                    ->modalSubmitActionLabel('Generate All')
                    ->action(function (): void {
                        $event = $this->getRecord();

                        $attendeesCount = $event->attendees()
                            ->whereNotIn('status', [
                                'rejected',
                                'cancelled',
                                'waitlisted',
                                'pending_approval',
                            ])
                            ->count();

                        if ($attendeesCount === 0) {
                            Notification::make()
                                ->title('No eligible attendees found')
                                ->body(
                                    'This event does not currently have attendees eligible for badge generation.'
                                )
                                ->warning()
                                ->send();

                            return;
                        }

                        GenerateEventBadgesJob::dispatch(
                            $event->id,
                            false
                        );

                        Notification::make()
                            ->title('Badge generation started')
                            ->body(
                                "Generating badges for {$attendeesCount} attendee(s) in the background."
                            )
                            ->success()
                            ->send();
                    }),

                Action::make('generate_missing_badges')
                    ->label('Generate Missing Badges')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Generate missing badges only?')
                    ->modalDescription(
                        'This will generate badges for eligible attendees whose badge is missing, pending, generating, or failed.'
                    )
                    ->modalSubmitActionLabel('Generate Missing')
                    ->action(function (): void {
                        $event = $this->getRecord();

                        $query = $event->attendees()
                            ->whereNotIn('status', [
                                'rejected',
                                'cancelled',
                                'waitlisted',
                                'pending_approval',
                            ])
                            ->where(function ($query): void {
                                $query
                                    ->whereNull('badge_path')
                                    ->orWhere('badge_path', '');

                                if (
                                    Schema::hasColumn(
                                        'attendees',
                                        'badge_status'
                                    )
                                ) {
                                    $query
                                        ->orWhereNull('badge_status')
                                        ->orWhereIn(
                                            'badge_status',
                                            [
                                                'pending',
                                                'generating',
                                                'failed',
                                            ]
                                        );
                                }
                            });

                        $missingBadgesCount = $query->count();

                        if ($missingBadgesCount === 0) {
                            Notification::make()
                                ->title('No missing badges')
                                ->body(
                                    'All eligible attendees already have badges.'
                                )
                                ->success()
                                ->send();

                            return;
                        }

                        GenerateEventBadgesJob::dispatch(
                            $event->id,
                            true
                        );

                        Notification::make()
                            ->title('Missing badge generation started')
                            ->body(
                                "Generating {$missingBadgesCount} missing or failed badge(s) in the background."
                            )
                            ->success()
                            ->send();
                    }),

                Action::make('check_in_station')
                    ->label('Check-in Station')
                    ->icon('heroicon-o-qr-code')
                    ->color('info')
                    ->url(
                        fn (): string =>
                            CheckInStation::getUrl([
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),

                Action::make('attendance_dashboard')
                    ->label('Attendance Dashboard')
                    ->icon('heroicon-o-chart-bar-square')
                    ->color('primary')
                    ->visible(
                        fn (): bool =>
                            ! (auth()->user()?->isTicketOrganizer() ?? false)
                    )
                    ->url(
                        fn (): string =>
                            AttendanceDashboard::getUrl([
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),

                Action::make('attendance_report')
                    ->label('Attendance Report')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('gray')
                    ->visible(
                        fn (): bool =>
                            ! (auth()->user()?->isTicketOrganizer() ?? false)
                    )
                    ->url(
                        fn (): string =>
                            AttendanceReport::getUrl([
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),

                Action::make('communication_center')
                    ->label('Communication Center')
                    ->icon('heroicon-o-megaphone')
                    ->color('warning')
                    ->visible(
                        fn (): bool =>
                            CommunicationCenter::canAccess()
                    )
                    ->url(
                        fn (): string =>
                            CommunicationCenter::getUrl([
                                'event_id' =>
                                    $this->getRecord()->id,
                            ])
                    ),
            ])
                ->label('Quick actions')
                ->icon('heroicon-o-bolt')
                ->button()
                ->color('gray'),

            ActionGroup::make([
                Action::make('export_all_attendees')
                    ->label('All Attendees')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function () {
                        return Excel::download(
                            new AttendeesExport(
                                null,
                                $this->getRecord()->id
                            ),
                            $this->reportFileName(
                                'all-attendees'
                            )
                        );
                    }),

                Action::make('export_checked_in')
                    ->label('Checked-In')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->action(function () {
                        return Excel::download(
                            new AttendeesExport(
                                'checked_in',
                                $this->getRecord()->id
                            ),
                            $this->reportFileName(
                                'checked-in-attendees'
                            )
                        );
                    }),

                Action::make('export_not_checked_in')
                    ->label('Not Checked-In')
                    ->icon('heroicon-o-x-circle')
                    ->color('warning')
                    ->action(function () {
                        return Excel::download(
                            new AttendeesExport(
                                'not_checked_in',
                                $this->getRecord()->id
                            ),
                            $this->reportFileName(
                                'not-checked-in-attendees'
                            )
                        );
                    }),

                Action::make('export_badge_generated')
                    ->label('Badges Generated')
                    ->icon('heroicon-o-identification')
                    ->color('success')
                    ->action(function () {
                        return Excel::download(
                            new AttendeesExport(
                                'badge_generated',
                                $this->getRecord()->id
                            ),
                            $this->reportFileName(
                                'badge-generated-attendees'
                            )
                        );
                    }),

                Action::make('export_badge_pending')
                    ->label('Badges Pending')
                    ->icon('heroicon-o-clock')
                    ->color('warning')
                    ->action(function () {
                        return Excel::download(
                            new AttendeesExport(
                                'badge_pending',
                                $this->getRecord()->id
                            ),
                            $this->reportFileName(
                                'badge-pending-attendees'
                            )
                        );
                    }),

                Action::make('export_badge_printed')
                    ->label('Badges Printed')
                    ->icon('heroicon-o-printer')
                    ->color('info')
                    ->action(function () {
                        return Excel::download(
                            new AttendeesExport(
                                'badge_printed',
                                $this->getRecord()->id
                            ),
                            $this->reportFileName(
                                'badge-printed-attendees'
                            )
                        );
                    }),
            ])
                ->label('Export reports')
                ->icon('heroicon-o-document-arrow-down')
                ->button()
                ->color('gray'),

            DeleteAction::make(),
        ];
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Event Settings';
    }

    protected function reportFileName(
        string $type
    ): string {
        $eventName = str(
            $this->getRecord()->name
        )
            ->slug()
            ->toString();

        return $eventName
            . '-'
            . $type
            . '-'
            . now()->format('Y-m-d-His')
            . '.xlsx';
    }
}
