<?php

namespace App\Jobs;

use App\Models\Attendee;
use App\Services\BadgeGenerationService;
use App\Services\RegistrationCommunicationEligibility;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class GenerateAttendeeBadgeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 20;
    public int $timeout = 60;
    public int $maxExceptions = 3;
    public array $backoff = [30, 60, 120];

    public function __construct(
        public int $eventId,
        public int $attendeeId,
        public bool $onlyMissing = true,
    ) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('badge-attendee:'.$this->attendeeId))
            ->releaseAfter(30)->expireAfter(90)];
    }

    public function handle(BadgeGenerationService $generator, RegistrationCommunicationEligibility $eligibility): void
    {
        $attendee = Attendee::query()->where('event_id', $this->eventId)
            ->with(['event.paymentSetting', 'category', 'badgeType', 'qrToken'])
            ->find($this->attendeeId);

        if (! $attendee || ! $eligibility->allows($attendee)) {
            return;
        }

        if ($this->onlyMissing && $attendee->badgeSvgExists()) {
            return;
        }

        $generator->generateForAttendee($attendee);
    }
}
