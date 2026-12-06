<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Models\Attendee;
use App\Models\CheckIn;
use App\Models\Event;
use App\Models\TicketOrder;
use App\Models\User;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

class EventWorkspace extends Page
{
    protected static string $resource = EventResource::class;

    protected string $view = 'filament.resources.events.pages.event-workspace';

    protected Width | string | null $maxContentWidth = Width::Full;

    #[Locked]
    public int $eventId;

    public function mount(int|string $record): void
    {
        abort_unless(ctype_digit((string) $record), 404);
        $this->eventId = (int) $record;
        $this->event();
    }

    public static function authorizedEvents(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $query = Event::query()->accessibleBy($user);

        if ($user->is_gate_staff) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isTicketOrganizer()) {
            $query->whereIn('events.id', $user->assignedTicketingEventIds());
        }

        return $query;
    }

    public function event(): Event
    {
        $user = auth()->user();
        abort_unless($user instanceof User && ! $user->is_gate_staff, 403);

        return static::authorizedEvents($user)->whereKey($this->eventId)->firstOrFail();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->event()->name;
    }

    public function moduleLinks(): array
    {
        return static::linksFor($this->event());
    }

    public static function linksFor(Event $event): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && ! $user->is_gate_staff, 403);
        $event = static::authorizedEvents($user)->whereKey($event->id)->firstOrFail();
        $links = [];

        if ($event->canBeManagedBy($user)) {
            $links[] = [
                'label' => 'Event settings',
                'icon' => 'heroicon-o-cog-6-tooth',
                'url' => EventResource::getUrl('edit', ['record' => $event]),
            ];
            $links[] = [
                'label' => 'Certificates',
                'icon' => 'heroicon-o-academic-cap',
                'url' => EventResource::getUrl('certificates', ['record' => $event]),
            ];
        }

        if ($event->canBeCheckedInBy($user)
            && in_array($event->status, [Event::STATUS_ACTIVE, Event::STATUS_DRAFT], true)) {
            $links[] = [
                'label' => 'Check-in station',
                'icon' => 'heroicon-o-qr-code',
                'url' => \App\Filament\Pages\CheckInStation::getUrl(['event_id' => $event->id]),
            ];
        }

        if ($user->canManageEventCommunication($event)) {
            $links[] = [
                'label' => 'Communications',
                'icon' => 'heroicon-o-envelope',
                'url' => \App\Filament\Pages\CommunicationCenter::getUrl(['event_id' => $event->id]),
            ];
        }

        $ticketingConfigured = (bool) $event->ticketSetting?->ticket_sales_enabled
            || $event->ticketTypes()->exists()
            || $event->ticketOrders()->exists();

        $canManageTickets = $event->canBeManagedBy($user)
            || ($user->isTicketOrganizer() && $user->assignedTicketingEvents()->whereKey($event->id)->exists());

        if ($ticketingConfigured && $canManageTickets
            && \App\Filament\Resources\TicketOrders\TicketOrderResource::canViewAny()) {
            $links[] = [
                'label' => 'Ticket orders',
                'icon' => 'heroicon-o-ticket',
                'url' => \App\Filament\Resources\TicketOrders\TicketOrderResource::getUrl('index', [
                    'event_id' => $event->id,
                ]),
            ];
        }

        if ($ticketingConfigured && \App\Filament\Resources\TicketTypes\TicketTypeResource::authorizedEvents($user)->whereKey($event->id)->exists()) {
            $links[] = [
                'label' => 'Ticket types',
                'icon' => 'heroicon-o-ticket',
                'url' => \App\Filament\Resources\TicketTypes\TicketTypeResource::getUrl('index', ['event_id' => $event->id]),
            ];
        }

        if (($event->canManageRegistrationBy($user) || $event->canViewReportsBy($user))
            && \App\Filament\Resources\Attendees\AttendeeResource::canViewAny()) {
            $links[] = [
                'label' => 'Attendees',
                'icon' => 'heroicon-o-users',
                'url' => \App\Filament\Resources\Attendees\AttendeeResource::getUrl('index', [
                    'event_id' => $event->id,
                ]),
            ];
        }

        if ($event->canBeManagedBy($user)) {
            $relations = EventResource::getRelations();
            foreach ([
                ['Ticket templates', 'heroicon-o-document-duplicate', \App\Filament\Resources\Events\RelationManagers\TicketTemplatesRelationManager::class],
                ['Event team', 'heroicon-o-user-group', \App\Filament\Resources\Events\RelationManagers\EventStaffRelationManager::class],
                ['Event communication records', 'heroicon-o-envelope', \App\Filament\Resources\Events\RelationManagers\CommunicationsRelationManager::class],
                ['Event attendee records', 'heroicon-o-users', \App\Filament\Resources\Events\RelationManagers\AttendeesRelationManager::class],
                ['Check-in points', 'heroicon-o-map-pin', \App\Filament\Resources\Events\RelationManagers\CheckInPointsRelationManager::class],
                ['Check-in records', 'heroicon-o-clipboard-document-check', \App\Filament\Resources\Events\RelationManagers\CheckInsRelationManager::class],
                ['Participant Types', 'heroicon-o-user-group', \App\Filament\Resources\Events\RelationManagers\AttendeeCategoriesRelationManager::class],
                ['Registration', 'heroicon-o-clipboard-document-list', \App\Filament\Resources\Events\RelationManagers\RegistrationFieldsRelationManager::class],
                ['Event days', 'heroicon-o-calendar', \App\Filament\Resources\Events\RelationManagers\DaysRelationManager::class],
                ['Programme', 'heroicon-o-calendar-days', \App\Filament\Resources\Events\RelationManagers\SessionsRelationManager::class],
                ['Badge templates', 'heroicon-o-identification', \App\Filament\Resources\Events\RelationManagers\BadgeTemplatesRelationManager::class],
                ['Merchandise products', 'heroicon-o-shopping-bag', \App\Filament\Resources\Events\RelationManagers\MerchandiseRelationManager::class],
                ['Attendee merchandise', 'heroicon-o-clipboard-document-list', \App\Filament\Resources\Events\RelationManagers\MerchandiseOrdersRelationManager::class],
                ['Badge types', 'heroicon-o-tag', \App\Filament\Resources\Events\RelationManagers\BadgeTypesRelationManager::class],
            ] as [$label, $icon, $manager]) {
                $key = array_search($manager, $relations, true);
                if ($key !== false && $manager::canViewForRecord($event, EditEvent::class)) {
                    $links[] = [
                        'label' => $label,
                        'icon' => $icon,
                        'url' => EventResource::getUrl('edit', ['record' => $event, 'relation' => $key]),
                        'relation' => (string) $key,
                    ];
                }
            }
        }

        if (\App\Filament\Pages\BadgePrintStation::authorizedBadgeEvents($user)->whereKey($event->id)->exists()
            && ($event->registration_auto_generate_badge || $event->badgeTypes()->exists()
                || $event->badgeTemplates()->exists() || $event->attendees()->whereNotNull('badge_path')->exists())) {
            if ($event->canManageBadgesBy($user)) {
                $links[] = [
                    'label' => 'Badge Management',
                    'icon' => 'heroicon-o-identification',
                    'url' => \App\Filament\Pages\BadgeOverview::getUrl(['event_id' => $event->id]),
                ];
            }

            $links[] = [
                'label' => 'Badge printing',
                'icon' => 'heroicon-o-printer',
                'url' => \App\Filament\Pages\BadgePrintStation::getUrl(['event_id' => $event->id]),
            ];
        }

        $shopConfigured = $event->merchandise_section_enabled
            || \App\Models\MerchandiseProduct::query()->where('event_id', $event->id)->exists()
            || \App\Models\MerchandiseOrder::query()->where('event_id', $event->id)->exists();

        if ($shopConfigured) {
            foreach ([
                ['Shop products', 'heroicon-o-shopping-bag', \App\Filament\Resources\MerchandiseProducts\MerchandiseProductResource::class],
                ['Shop orders', 'heroicon-o-clipboard-document-list', \App\Filament\Resources\MerchandiseOrders\MerchandiseOrderResource::class],
            ] as [$label, $icon, $resource]) {
                if ($resource::canManageMerchandiseFor($event)) {
                    $links[] = [
                        'label' => $label,
                        'icon' => $icon,
                        'url' => $resource::getUrl('index', ['event_id' => $event->id]),
                    ];
                }
            }
        }

        if (EventFinanceWorkspace::canViewFinance($event, $user)) {
            $links[] = [
                'label' => 'Finance overview',
                'icon' => 'heroicon-o-banknotes',
                'url' => EventResource::getUrl('finance', ['record' => $event]),
            ];
            $links[] = [
                'label' => 'Payments',
                'icon' => 'heroicon-o-credit-card',
                'url' => \App\Filament\Resources\Payments\PaymentResource::getUrl('index', ['event_id' => $event->id]),
            ];
        }

        if (EventFinancialAudit::canViewAudit($event, $user)) {
            $links[] = [
                'label' => 'Financial audit',
                'icon' => 'heroicon-o-clipboard-document-list',
                'url' => EventResource::getUrl('financial-audit', ['record' => $event]),
            ];
        }

        if ($event->canViewReportsBy($user) && ! $user->isTicketOrganizer()) {
            foreach ([
                ['Attendee report', \App\Filament\Pages\AttendeeReport::class],
                ['Attendance report', \App\Filament\Pages\AttendanceReport::class],
                ['Attendance dashboard', \App\Filament\Pages\AttendanceDashboard::class],
            ] as [$label, $page]) {
                $links[] = [
                    'label' => $label,
                    'icon' => 'heroicon-o-clipboard-document-list',
                    'url' => $page::getUrl(['event_id' => $event->id]),
                ];
            }
        }

        if ($ticketingConfigured && EventTicketSalesReport::canViewSales($event, $user)) {
            $links[] = [
                'label' => 'Ticket sales report',
                'icon' => 'heroicon-o-ticket',
                'url' => EventResource::getUrl('ticket-sales-report', ['record' => $event]),
            ];
        }

        if ($shopConfigured && EventMerchandiseSalesReport::canViewSales($event, $user)) {
            $links[] = [
                'label' => 'Merchandise sales report',
                'icon' => 'heroicon-o-shopping-bag',
                'url' => EventResource::getUrl('merchandise-sales-report', ['record' => $event]),
            ];
        }

        if (EventPerformanceReport::canViewPerformance($event, $user)) {
            $links[] = [
                'label' => 'Event performance',
                'icon' => 'heroicon-o-document-chart-bar',
                'url' => EventResource::getUrl('performance-report', ['record' => $event]),
            ];
        }

        return $links;
    }

    public function publicAdmissionLinks(): array
    {
        $event = $this->event();
        $user = auth()->user();
        $links = [];

        if (blank($event->slug)) {
            return $links;
        }

        if ($event->canManageRegistrationBy($user) && $event->registration_is_open) {
            $links[] = [
                'label' => 'Public registration',
                'url' => route('public.registration.show', ['event' => $event->slug]),
                'available' => EventResource::canOpenPublicRegistration($event),
            ];
        }

        if (($event->canBeManagedBy($user) || ($user->isTicketOrganizer()
                && $user->assignedTicketingEvents()->whereKey($event->id)->exists()))
            && $event->ticketSetting?->ticket_sales_enabled) {
            $links[] = [
                'label' => 'Ticket sales',
                'url' => route('public.tickets.buy', ['event' => $event->slug]),
                'available' => $event->isActive() && $event->ticketSetting->salesAreOpen(),
            ];
        }

        return $links;
    }

    public function publicationBlockers(): ?array
    {
        $event = $this->event();
        if (! $event->isDraft() || ! EventResource::canEdit($event)) {
            return null;
        }

        return app(\App\Services\EventPublicationReadiness::class)->blockers($event);
    }

    public function registrationMetrics(): ?array
    {
        $event = $this->event();
        $user = auth()->user();

        if (! \App\Services\RegistrationCategoryFinancialReport::canView($event, $user) || ! $event->paymentsAreEnabled()) {
            return null;
        }

        $rows = collect(app(\App\Services\RegistrationCategoryFinancialReport::class)->rows($event, $user));

        return [
            'registered' => $rows->sum('registered'),
            'paid' => $rows->sum('paid'),
            'unpaid' => $rows->sum('unpaid'),
            'complimentary' => $rows->sum('complimentary'),
            'unknown_price' => $rows->sum('unknown_price'),
            'revenue' => $rows->filter(fn (array $row): bool => $row['completed_payments'] > 0)
                ->groupBy('currency')
                ->map(fn ($currencyRows): int => $currencyRows->sum('completed_cents'))
                ->all(),
        ];
    }

    public function metrics(): array
    {
        $event = $this->event();
        $user = auth()->user();
        $stats = [];

        if ($event->canViewReportsBy($user) || $event->canManageRegistrationBy($user)) {
            $attendees = $event->attendees();
            $stats[] = ['label' => 'Attendees', 'value' => (clone $attendees)->count(), 'icon' => 'heroicon-o-users'];

            if ($event->registration_is_open || (clone $attendees)->exists()) {
                $stats[] = ['label' => 'Pending approval', 'value' => (clone $attendees)->where('status', 'pending_approval')->count(), 'icon' => 'heroicon-o-document-check'];
                $stats[] = ['label' => 'Waitlist', 'value' => (clone $attendees)->where('status', 'waitlisted')->count(), 'icon' => 'heroicon-o-user-group'];
                if ($event->capacity > 0) {
                    $eligible = (clone $attendees)->whereNotIn('status', ['pending_approval', 'waitlisted', 'cancelled', 'rejected'])->count();
                    $stats[] = ['label' => 'Remaining capacity', 'value' => max(0, $event->capacity - $eligible), 'icon' => 'heroicon-o-users'];
                }
            }
        }

        if ($event->canViewReportsBy($user) || $event->canBeCheckedInBy($user)) {
            $stats[] = ['label' => 'Checked in', 'value' => CheckIn::query()->where('event_id', $event->id)->whereNull('event_session_id')->distinct('attendee_id')->count('attendee_id'), 'icon' => 'heroicon-o-qr-code'];
        }

        $ticketingConfigured = (bool) $event->ticketSetting?->ticket_sales_enabled
            || $event->ticketTypes()->exists()
            || $event->ticketOrders()->exists();

        if ($ticketingConfigured && ($event->canBeManagedBy($user) || ($user->isTicketOrganizer() && $user->assignedTicketingEvents()->where('events.id', $event->id)->exists()))) {
            $orders = TicketOrder::query()->where('event_id', $event->id)->where('status', TicketOrder::STATUS_PAID);
            $stats[] = ['label' => 'Paid orders', 'value' => (clone $orders)->count(), 'icon' => 'heroicon-o-shopping-cart'];
            $stats[] = ['label' => 'Tickets sold', 'value' => (clone $orders)->sum('quantity'), 'icon' => 'heroicon-o-ticket'];
        }

        return $stats;
    }
}
