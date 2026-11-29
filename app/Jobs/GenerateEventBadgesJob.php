<?php

namespace App\Jobs;

use App\Models\Event;
use App\Services\BadgeGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use App\Services\RegistrationCommunicationEligibility;
use Throwable;

class GenerateEventBadgesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public int $eventId,
        public bool $onlyMissing = false,
        public ?array $attendeeIds = null,
    ) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('event-badges:'.$this->eventId))->dontRelease()->expireAfter(600)];
    }

    public function handle(BadgeGenerationService $badgeGenerationService): void
    {
        $event = Event::query()->find($this->eventId);

        if (! $event) {
            return;
        }

        $query = $event->attendees()
            ->with(['event', 'category', 'badgeType', 'qrToken'])
            ->orderBy('id');

        if ($this->attendeeIds !== null) {
            $query->whereIn('attendees.id', $this->attendeeIds);
        }

        $query->chunkById(50, function ($attendees) use ($badgeGenerationService) {
            foreach ($attendees as $attendee) {
                if (! app(RegistrationCommunicationEligibility::class)->allows($attendee)) {
                    continue;
                }

                if ($this->onlyMissing && $attendee->badgeSvgExists()) {
                    continue;
                }

                try {
                    $badgeGenerationService->generateForAttendee($attendee);
                } catch (Throwable $e) {
                    report($e);

                    $failedData = [];

                    if (Schema::hasColumn('attendees', 'badge_status')) {
                        $failedData['badge_status'] = 'failed';
                    }

                    if ($failedData !== []) {
                        $attendee->forceFill($failedData)->save();
                    }
                }
            }
        });
    }
}