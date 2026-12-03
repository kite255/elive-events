<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventSession;
use Tests\TestCase;

class EventVenueInheritanceTest extends TestCase
{
    public function test_day_uses_its_own_venue_or_the_main_event_venue(): void
    {
        $event = new Event(['venue' => 'Main hall']);
        $day = new EventDay(['venue_name' => 'Second hall']);
        $day->setRelation('event', $event);

        $this->assertSame('Second hall', $day->effectiveVenue());

        $day->venue_name = null;
        $this->assertSame('Main hall', $day->effectiveVenue());

        $day->venue_name = '   ';
        $this->assertSame('Main hall', $day->effectiveVenue());
    }

    public function test_session_uses_its_own_venue_then_day_then_event(): void
    {
        $event = new Event(['venue' => 'Main hall']);
        $event->id = 1;
        $day = new EventDay(['event_id' => 1, 'venue_name' => 'Second hall']);
        $session = new EventSession(['event_id' => 1, 'venue_name' => 'Room A']);
        $session->setRelation('event', $event);
        $session->setRelation('eventDay', $day);

        $this->assertSame('Room A', $session->effectiveVenue());

        $session->venue_name = null;
        $this->assertSame('Second hall', $session->effectiveVenue());

        $day->venue_name = null;
        $this->assertSame('Main hall', $session->effectiveVenue());

        $day->venue_name = 'Other event hall';
        $day->event_id = 2;
        $this->assertSame('Main hall', $session->effectiveVenue());

        $session->setRelation('eventDay', null);
        $this->assertSame('Main hall', $session->effectiveVenue());

        $event->venue = null;
        $this->assertNull($session->effectiveVenue());
    }
}
