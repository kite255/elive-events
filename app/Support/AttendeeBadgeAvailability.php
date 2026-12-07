<?php

namespace App\Support;

use App\Models\Attendee;
use App\Services\RegistrationCommunicationEligibility;
use WeakMap;

final class AttendeeBadgeAvailability
{
    /** @var WeakMap<Attendee, bool> */
    private WeakMap $results;

    public function __construct(
        private readonly RegistrationCommunicationEligibility $eligibility,
    ) {
        $this->results = new WeakMap();
    }

    /**
     * Display-only evaluation.
     *
     * Never use this result to authorize a badge action,
     * download, delivery, generation or status mutation.
     */
    public function forDisplay(Attendee $attendee): bool
    {
        if (! isset($this->results[$attendee])) {
            $this->results[$attendee] =
                $this->eligibility->allows($attendee)
                && $attendee->badgeSvgExists();
        }

        return $this->results[$attendee];
    }
}
