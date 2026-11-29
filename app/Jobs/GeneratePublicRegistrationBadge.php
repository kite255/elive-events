<?php

namespace App\Jobs;

use App\Models\Attendee;
use App\Services\BadgeGenerationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class GeneratePublicRegistrationBadge implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 75;
    public int $uniqueFor = 86400;

    public function __construct(public int $attendeeId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return (string) $this->attendeeId;
    }

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(BadgeGenerationService $badges): void
    {
        $attendee = Attendee::with('event.paymentSetting')->find($this->attendeeId);

        if (! $attendee || ! $attendee->isApproved()
            || ! $attendee->event?->registration_auto_generate_badge) {
            return;
        }

        if (! app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee)) {
            return;
        }

        if (filled($attendee->badge_path)
            && Storage::disk('public')->exists($attendee->badge_path)) {
            return;
        }

        $badges->generateForAttendee($attendee);
    }
}
