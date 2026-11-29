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

    public ?int $eventId = null;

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
            $this->eventId = (int) $id;
        } else {
            $this->eventId = $events->orderByDesc('id')->value('id');
        }
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $events = BadgePrintStation::authorizedBadgeEvents(auth()->user())->orderByDesc('id')->get(['id', 'name']);
        $event = $events->firstWhere('id', $this->eventId);
        abort_unless($this->eventId === null || $event instanceof Event, 403);

        $stats = ['Attendees' => 0, 'Badge records' => 0, 'Printed status' => 0, 'Failed status' => 0, 'No badge record' => 0];
        if ($event) {
            $query = Attendee::query()->where('event_id', $event->id);
            $stats['Attendees'] = (clone $query)->count();
            $stats['Badge records'] = (clone $query)->whereNotNull('badge_path')->where('badge_path', '!=', '')->count();
            $stats['Printed status'] = (clone $query)->where('badge_status', 'printed')->count();
            $stats['Failed status'] = (clone $query)->where('badge_status', 'failed')->count();
            $stats['No badge record'] = $stats['Attendees'] - $stats['Badge records'];
        }

        return [
            'events' => $events,
            'selectedEvent' => $event,
            'stats' => $stats,
            'printUrl' => $event ? BadgePrintStation::getUrl(['event_id' => $event->id]) : null,
        ];
    }
}
