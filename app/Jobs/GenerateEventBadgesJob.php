<?php

namespace App\Jobs;

use App\Models\Event;
use App\Services\BadgeGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateEventBadgesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;
    public array $backoff = [30, 60];

    public function __construct(
        public int $eventId,
        public bool $onlyMissing = false,
        public ?array $attendeeIds = null,
    ) {}

    public function handle(BadgeGenerationService $badgeGenerationService): void
    {
        $event = Event::query()->find($this->eventId);

        if (! $event) {
            return;
        }

        $query = $event->attendees()->select('attendees.id');

        if ($this->attendeeIds !== null) {
            $query->whereIn('attendees.id', $this->attendeeIds);
        }

        $query->chunkById(100, function ($attendees) {
            foreach ($attendees as $attendee) {
                $job = new GenerateAttendeeBadgeJob($this->eventId, $attendee->id, $this->onlyMissing);
                $job->onConnection($this->connection)->onQueue($this->queue);
                dispatch($job);
            }
        }, 'attendees.id', 'id');
    }
}
