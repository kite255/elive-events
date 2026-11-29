<?php

namespace App\Filament\Pages;

use App\Models\Attendee;
use App\Models\Event;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class BadgeOverview extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationLabel = 'Badge Overview';
    protected static ?string $title = 'Badge Management';
    protected static string|UnitEnum|null $navigationGroup = 'Badges';
    protected static ?int $navigationSort = 0;
    protected string $view = 'filament.pages.badge-overview';

    use \Livewire\WithPagination;

    public ?int $eventId = null;

    #[\Livewire\Attributes\Locked]
    public ?int $workspaceEventId = null;
    public string $search = '';
    public string $badgeFilter = 'all';
    public array $selectedAttendees = [];
    public string $categoryFilter = 'all';
    public string $badgeTypeFilter = 'all';

    public function updatedEventId(): void { $this->eventId = $this->workspaceEventId ?? $this->eventId; $this->categoryFilter = 'all'; $this->badgeTypeFilter = 'all'; $this->selectedAttendees = []; $this->resetPage(); }
    public function updatedCategoryFilter(): void { $this->clearSelection(); $this->resetPage(); }
    public function updatedBadgeTypeFilter(): void { $this->clearSelection(); $this->resetPage(); }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->badgeFilter = 'all';
        $this->categoryFilter = 'all';
        $this->badgeTypeFilter = 'all';
        $this->clearSelection();
        $this->resetPage();
    }
    public function updatedSearch(): void { $this->selectedAttendees = []; $this->resetPage(); }
    public function updatedBadgeFilter(): void { $this->selectedAttendees = []; $this->resetPage(); }

    public static function canAccess(): bool
    {
        return BadgePrintStation::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $events = BadgePrintStation::authorizedBadgeEvents(auth()->user());
        if (request()->has('event_id')) {
            $id = request()->query('event_id');
            abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);
            abort_unless((clone $events)->whereKey((int) $id)->exists(), 403);
            $this->workspaceEventId = (int) $id;
            $this->eventId = $this->workspaceEventId;
        } else {
            $this->eventId = (clone $events)->has('attendees')->orderByDesc('id')->value('id') ?? $events->orderByDesc('id')->value('id');
        }
    }

    private function scopedBadgeEvents(): \Illuminate\Database\Eloquent\Builder
    {
        $query = BadgePrintStation::authorizedBadgeEvents(auth()->user());
        if ($this->workspaceEventId !== null) {
            abort_unless($this->eventId === $this->workspaceEventId, 403);
            $query->whereKey($this->workspaceEventId);
        }

        return $query;
    }

    private function authorizedAttendee(int $id): Attendee
    {
        abort_unless(static::canAccess() && $this->eventId !== null, 403);
        $event = $this->scopedBadgeEvents()->whereKey($this->eventId)->first();
        abort_unless($event && $event->canManageBadgesBy(auth()->user()), 403);

        $attendee = Attendee::query()->where('event_id', $event->id)->findOrFail($id);
        abort_unless(app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee), 403);

        return $attendee;
    }

    public function downloadBadge(int $id, string $format)
    {
        $attendee = $this->authorizedAttendee($id);
        $path = match ($format) {
            'png' => $attendee->badgePngPath(),
            'pdf' => $attendee->badgePdfPath(),
            default => abort(422),
        };

        abort_unless($path && str_starts_with($path, 'events/'.$attendee->event_id.'/badges/')
            && ! str_contains($path, '..') && \App\Services\BadgeStorage::exists($path), 404);

        return \App\Services\BadgeStorage::diskFor($path)->download($path, basename($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function generateBadge(int $id): void
    {
        $attendee = $this->authorizedAttendee($id);

        try {
            app(\App\Services\BadgeGenerationService::class)->generateForAttendee($attendee);
            abort_unless($attendee->refresh()->badgeSvgExists(), 422);
            \Filament\Notifications\Notification::make()->title('Badge generated')->success()->send();
        } catch (\Throwable $exception) {
            report($exception);
            \Filament\Notifications\Notification::make()->title('Badge generation failed')->danger()->send();
        }
    }

    public function resendBadge(int $id, string $channel): void
    {
        $attendee = $this->authorizedAttendee($id);
        abort_unless(\App\Filament\Resources\Attendees\AttendeeResource::canManageBadge($attendee), 403);
        $delivery = app(\App\Services\BadgeDeliveryService::class);
        abort_unless(array_key_exists($channel, $delivery->availableChannels($attendee)), 422);

        try {
            $delivery->resend($attendee, $channel);
            \Filament\Notifications\Notification::make()->title('Badge delivery queued')->success()->send();
        } catch (\Throwable $exception) {
            report($exception);
            \Filament\Notifications\Notification::make()->title('Badge delivery could not be queued')->danger()->send();
        }
    }

    public function generateMissingBadges(int $eventId): void
    {
        abort_unless(static::canAccess() && $this->eventId === $eventId, 403);
        $event = $this->scopedBadgeEvents()->whereKey($eventId)->first();
        abort_unless($event && $event->canManageBadgesBy(auth()->user()), 403);

        try {
            \App\Jobs\GenerateEventBadgesJob::dispatch($event->id, true);
            \Filament\Notifications\Notification::make()
                ->title('Missing badge generation requested')
                ->body('Eligible attendees without an available badge will be processed. Existing badges are retained.')
                ->success()->send();
        } catch (\Throwable $exception) {
            report($exception);
            \Filament\Notifications\Notification::make()->title('Could not request badge generation')->danger()->send();
        }
    }

    public function clearSelection(): void
    {
        $this->selectedAttendees = [];
    }

    private function selectedRecords(int $eventId): \Illuminate\Database\Eloquent\Collection
    {
        abort_unless(static::canAccess() && $this->eventId === $eventId, 403);
        $event = $this->scopedBadgeEvents()->whereKey($eventId)->first();
        abort_unless($event && $event->canManageBadgesBy(auth()->user()), 403);
        $this->validate([
            'selectedAttendees' => ['required', 'array', 'min:1', 'max:100'],
            'selectedAttendees.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $ids = array_map('intval', $this->selectedAttendees);
        $attendees = Attendee::query()->where('event_id', $event->id)->whereIn('id', $ids)->get();
        abort_unless($attendees->count() === count($ids), 403);
        return $attendees;
    }

    public function generateSelectedBadges(int $eventId): void
    {
        $attendees = $this->selectedRecords($eventId);
        $eligibleIds = $attendees->filter(fn (Attendee $attendee) =>
            app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee)
            && ! $attendee->badgeSvgExists())->modelKeys();

        if ($eligibleIds === []) {
            \Filament\Notifications\Notification::make()->title('No eligible missing badges selected')->warning()->send();
            return;
        }

        try {
            \App\Jobs\GenerateEventBadgesJob::dispatch($eventId, true, $eligibleIds);
            $this->clearSelection();
            \Filament\Notifications\Notification::make()
                ->title('Selected badge generation requested')
                ->body(count($eligibleIds).' eligible missing badge(s) requested; existing and ineligible badges skipped.')
                ->success()->send();
        } catch (\Throwable $exception) {
            report($exception);
            \Filament\Notifications\Notification::make()->title('Could not request badge generation')->danger()->send();
        }
    }

    private function readySelectedRecords(int $eventId): \Illuminate\Database\Eloquent\Collection
    {
        $attendees = $this->selectedRecords($eventId);
        abort_unless($attendees->every(fn (Attendee $attendee) =>
            app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee)), 403);

        return $attendees;
    }

    public function printSelected(int $eventId)
    {
        $attendees = $this->readySelectedRecords($eventId);
        if (! $attendees->every(fn (Attendee $attendee) => $attendee->badgeSvgExists() && filled($attendee->badgeUrl()))) {
            \Filament\Notifications\Notification::make()->title('Generate all selected badges before printing')->warning()->send();
            return;
        }

        return redirect()->route('badges.print', [
            'ids' => implode(',', $attendees->modelKeys()),
            'event_id' => $eventId,
            'ready_only' => 1,
        ]);
    }

    public function downloadSelected(int $eventId, string $format)
    {
        abort_unless(in_array($format, ['png', 'pdf'], true), 422);
        $attendees = $this->readySelectedRecords($eventId);
        $files = [];
        $bytes = 0;
        foreach ($attendees as $attendee) {
            $path = $format === 'png' ? $attendee->badgePngPath() : $attendee->badgePdfPath();
            if (! $path || ! str_starts_with($path, 'events/'.$eventId.'/badges/'.$format.'/')
                || str_contains($path, '..') || ! \App\Services\BadgeStorage::exists($path)) {
                \Filament\Notifications\Notification::make()->title('Selected badges are not all available in '.strtoupper($format))->warning()->send();
                return;
            }

            $disk = \App\Services\BadgeStorage::diskFor($path);
            $bytes += $disk->size($path);
            $files['attendee-'.$attendee->id.'.'.$format] = $disk->path($path);
        }

        if ($bytes > 32 * 1024 * 1024) {
            \Filament\Notifications\Notification::make()->title('Select a smaller batch (32 MB limit)')->warning()->send();
            return;
        }

        abort_unless(class_exists(\ZipArchive::class), 503);
        $temporary = tempnam(sys_get_temp_dir(), 'elive-badges-');
        abort_unless($temporary !== false, 500);
        $zip = new \ZipArchive();
        try {
            if ($zip->open($temporary, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Cannot create badge archive.');
            }
            foreach ($files as $name => $file) {
                if (! $zip->addFile($file, $name)) {
                    $zip->close();
                    throw new \RuntimeException('Cannot add badge to archive.');
                }
            }
            if (! $zip->close()) {
                throw new \RuntimeException('Cannot finalize badge archive.');
            }

            return response()->streamDownload(function () use ($temporary) {
                try {
                    readfile($temporary);
                } finally {
                    @unlink($temporary);
                }
            }, 'event-'.$eventId.'-badges-'.$format.'.zip', [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'private, no-store',
            ]);
        } catch (\Throwable $exception) {
            @unlink($temporary);
            report($exception);
            \Filament\Notifications\Notification::make()->title('Badge archive could not be created')->danger()->send();
        }
    }

    public function resendSelected(int $eventId, string $channel): void
    {
        abort_unless(in_array($channel, ['email', 'sms', 'whatsapp'], true), 422);
        $attendees = $this->readySelectedRecords($eventId);
        $delivery = app(\App\Services\BadgeDeliveryService::class);
        abort_unless($attendees->every(fn (Attendee $attendee) =>
            \App\Filament\Resources\Attendees\AttendeeResource::canManageBadge($attendee)), 403);

        $requested = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($attendees as $attendee) {
            if (! $attendee->badgeSvgExists() || ! array_key_exists($channel, $delivery->availableChannels($attendee))) {
                $skipped++;
                continue;
            }

            try {
                $lock = \Illuminate\Support\Facades\Cache::lock('badge-bulk-resend:'.$attendee->id.':'.$channel, 60);
                if (! $lock->get()) {
                    $skipped++;
                    continue;
                }
                try {
                    $recent = \App\Models\CommunicationLog::query()
                        ->where('event_id', $eventId)->where('attendee_id', $attendee->id)
                        ->where('purpose', \App\Models\CommunicationLog::PURPOSE_BADGE_RESEND)
                        ->where('channel', $channel)
                        ->where(function ($query) {
                            $query->whereIn('status', [\App\Models\CommunicationLog::STATUS_PENDING, \App\Models\CommunicationLog::STATUS_QUEUED, \App\Models\CommunicationLog::STATUS_SENDING])
                                ->orWhere('created_at', '>=', now()->subMinute());
                        })->exists();
                    if ($recent) {
                        $skipped++;
                        continue;
                    }
                    $delivery->resend($attendee, $channel);
                    $requested++;
                } finally {
                    $lock->release();
                }
            } catch (\Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $notification = \Filament\Notifications\Notification::make()
            ->title('Bulk badge resend results')
            ->body("Requested: {$requested}. Skipped: {$skipped}. Errors: {$failed}. Check communication logs for delivery status.");
        if ($failed || $skipped) {
            $notification->warning();
        } else {
            $notification->success();
        }
        $notification->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $events = $this->scopedBadgeEvents()->orderByDesc('id')->get(['id', 'name']);
        $event = $events->firstWhere('id', $this->eventId);
        abort_unless($this->eventId === null || $event instanceof Event, 403);

        $stats = ['Attendees' => 0, 'Badge records' => 0, 'Printed' => 0, 'Failed' => 0, 'No badge record' => 0];
        if ($event) {
            $query = Attendee::query()->where('event_id', $event->id);
            $stats['Attendees'] = (clone $query)->count();
            $stats['Badge records'] = (clone $query)->whereNotNull('badge_path')->where('badge_path', '!=', '')->count();
            $stats['Printed'] = (clone $query)->where('badge_status', 'printed')->count();
            $stats['Failed'] = (clone $query)->where('badge_status', 'failed')->count();
            $stats['No badge record'] = $stats['Attendees'] - $stats['Badge records'];
        }

        abort_unless(in_array($this->badgeFilter, ['all', 'generated', 'printed', 'failed', 'missing'], true), 422);
        $categories = $event ? $event->attendeeCategories()->orderBy('name')->pluck('name', 'id') : collect();
        $badgeTypes = $event ? $event->badgeTypes()->orderBy('name')->pluck('name', 'id') : collect();

        abort_unless(in_array($this->categoryFilter, ['all', 'none'], true)
            || (ctype_digit($this->categoryFilter) && $categories->has((int) $this->categoryFilter)), 422);
        abort_unless(in_array($this->badgeTypeFilter, ['all', 'none'], true)
            || (ctype_digit($this->badgeTypeFilter) && $badgeTypes->has((int) $this->badgeTypeFilter)), 422);

        $badges = null;
        if ($event) {
            $badges = Attendee::query()->where('event_id', $event->id)
                ->with(['event.paymentSetting', 'category', 'badgeType'])
                ->when($this->categoryFilter === 'none', fn ($q) => $q->whereNull('category_id'))
                ->when(ctype_digit($this->categoryFilter), fn ($q) => $q->where('category_id', (int) $this->categoryFilter))
                ->when($this->badgeTypeFilter === 'none', fn ($q) => $q->whereNull('badge_type_id'))
                ->when(ctype_digit($this->badgeTypeFilter), fn ($q) => $q->where('badge_type_id', (int) $this->badgeTypeFilter))
                ->when($this->badgeFilter === 'generated', fn ($q) => $q->whereNotNull('badge_path')->where('badge_path', '!=', ''))
                ->when(in_array($this->badgeFilter, ['printed', 'failed'], true), fn ($q) => $q->where('badge_status', $this->badgeFilter))
                ->when($this->badgeFilter === 'missing', fn ($q) => $q->where(fn ($sub) => $sub->whereNull('badge_path')->orWhere('badge_path', '')))
                ->when(trim($this->search) !== '', function ($q) {
                    $term = '%'.mb_strtolower(mb_substr(trim($this->search), 0, 100)).'%';
                    $q->where(fn ($sub) => $sub->whereRaw('LOWER(full_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(badge_number) LIKE ?', [$term]));
                })
                ->orderBy('full_name')->orderBy('id')->paginate(15);
        }

        $latestResends = collect();
        if ($event && $badges && $badges->isNotEmpty()) {
            $latestIds = \App\Models\CommunicationLog::query()
                ->where('event_id', $event->id)
                ->whereIn('attendee_id', $badges->getCollection()->modelKeys())
                ->where('purpose', \App\Models\CommunicationLog::PURPOSE_BADGE_RESEND)
                ->whereIn('channel', ['email', 'sms', 'whatsapp'])
                ->groupBy('attendee_id', 'channel')
                ->selectRaw('MAX(id) as id');

            $latestResends = \App\Models\CommunicationLog::query()
                ->where('event_id', $event->id)
                ->whereIn('id', $latestIds)
                ->get(['id', 'attendee_id', 'channel', 'status', 'created_at', 'updated_at', 'sent_at', 'delivered_at', 'failed_at', 'error'])
                ->groupBy('attendee_id');
        }

        return [
            'latestResends' => $latestResends,
            'badges' => $badges,
            'categories' => $categories,
            'badgeTypes' => $badgeTypes,
            'events' => $events,
            'selectedEvent' => $event,
            'stats' => $stats,
            'printUrl' => $event ? BadgePrintStation::getUrl(['event_id' => $event->id]) : null,
        ];
    }
}
