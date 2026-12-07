<?php

namespace Tests\Feature\Badges;

use App\Models\Attendee;
use App\Services\RegistrationCommunicationEligibility;
use App\Support\AttendeeBadgeAvailability;
use Mockery;
use Tests\TestCase;

class AttendeeBadgeAvailabilityTest extends TestCase
{
    public function test_repeated_display_checks_reuse_result(): void
    {
        $attendee = Mockery::mock(Attendee::class);
        $eligibility = Mockery::mock(
            RegistrationCommunicationEligibility::class
        );

        $eligibility->shouldReceive('allows')
            ->once()
            ->with($attendee)
            ->andReturnTrue();

        $attendee->shouldReceive('badgeSvgExists')
            ->once()
            ->andReturnTrue();

        $availability = new AttendeeBadgeAvailability(
            $eligibility
        );

        for ($i = 0; $i < 8; $i++) {
            $this->assertTrue(
                $availability->forDisplay($attendee)
            );
        }
    }

    public function test_ineligible_attendee_does_not_access_storage(): void
    {
        $attendee = Mockery::mock(Attendee::class);
        $eligibility = Mockery::mock(
            RegistrationCommunicationEligibility::class
        );

        $eligibility->shouldReceive('allows')
            ->once()
            ->with($attendee)
            ->andReturnFalse();

        $attendee->shouldNotReceive('badgeSvgExists');

        $availability = new AttendeeBadgeAvailability(
            $eligibility
        );

        $this->assertFalse($availability->forDisplay($attendee));
        $this->assertFalse($availability->forDisplay($attendee));
    }

    public function test_missing_badge_result_is_reused(): void
    {
        $attendee = Mockery::mock(Attendee::class);
        $eligibility = Mockery::mock(
            RegistrationCommunicationEligibility::class
        );

        $eligibility->shouldReceive('allows')
            ->once()
            ->with($attendee)
            ->andReturnTrue();

        $attendee->shouldReceive('badgeSvgExists')
            ->once()
            ->andReturnFalse();

        $availability = new AttendeeBadgeAvailability(
            $eligibility
        );

        $this->assertFalse($availability->forDisplay($attendee));
        $this->assertFalse($availability->forDisplay($attendee));
    }

    public function test_different_instances_are_evaluated_independently(): void
    {
        $first = Mockery::mock(Attendee::class);
        $second = Mockery::mock(Attendee::class);

        $eligibility = Mockery::mock(
            RegistrationCommunicationEligibility::class
        );

        $eligibility->shouldReceive('allows')
            ->once()
            ->with($first)
            ->andReturnTrue();

        $eligibility->shouldReceive('allows')
            ->once()
            ->with($second)
            ->andReturnFalse();

        $first->shouldReceive('badgeSvgExists')
            ->once()
            ->andReturnTrue();

        $second->shouldNotReceive('badgeSvgExists');

        $availability = new AttendeeBadgeAvailability(
            $eligibility
        );

        $this->assertTrue($availability->forDisplay($first));
        $this->assertFalse($availability->forDisplay($second));
    }

    public function test_new_evaluator_rechecks_eligibility(): void
    {
        $attendee = Mockery::mock(Attendee::class);
        $eligibility = Mockery::mock(
            RegistrationCommunicationEligibility::class
        );

        $eligibility->shouldReceive('allows')
            ->twice()
            ->with($attendee)
            ->andReturn(true, false);

        $attendee->shouldReceive('badgeSvgExists')
            ->once()
            ->andReturnTrue();

        $first = new AttendeeBadgeAvailability($eligibility);
        $second = new AttendeeBadgeAvailability($eligibility);

        $this->assertTrue($first->forDisplay($attendee));
        $this->assertFalse($second->forDisplay($attendee));
    }
}
