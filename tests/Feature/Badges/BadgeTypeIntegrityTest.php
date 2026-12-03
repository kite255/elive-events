<?php

namespace Tests\Feature\Badges;

use App\Models\Attendee;
use App\Models\BadgeType;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BadgeTypeIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $name): Event
    {
        $organization = Organization::create(['name' => $name.' organization']);

        return Event::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'status' => Event::STATUS_ACTIVE,
        ]);
    }

    public function test_default_switch_is_scoped_to_the_event(): void
    {
        $event = $this->event('First event');
        $other = $this->event('Second event');
        $first = BadgeType::create(['event_id' => $event->id, 'name' => 'Delegate', 'is_default' => true]);
        $second = BadgeType::create(['event_id' => $event->id, 'name' => 'VIP']);
        $outside = BadgeType::create(['event_id' => $other->id, 'name' => 'Delegate', 'is_default' => true]);

        $second->update(['is_default' => true]);

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);
        $this->assertTrue($outside->fresh()->is_default);
        $this->assertSame(1, BadgeType::where('event_id', $event->id)->where('is_default', true)->count());
    }

    public function test_database_rejects_a_second_default_even_without_model_events(): void
    {
        $event = $this->event('Constraint event');
        BadgeType::create(['event_id' => $event->id, 'name' => 'Delegate', 'is_default' => true]);
        $second = BadgeType::create(['event_id' => $event->id, 'name' => 'VIP']);

        $this->expectException(QueryException::class);
        DB::table('badge_types')->where('id', $second->id)->update(['is_default' => true]);
    }

    public function test_referenced_badge_type_cannot_be_deleted(): void
    {
        $event = $this->event('Deletion event');
        $type = BadgeType::create(['event_id' => $event->id, 'name' => 'Staff']);
        Attendee::create([
            'event_id' => $event->id,
            'badge_type_id' => $type->id,
            'full_name' => 'Participant',
            'status' => 'registered',
        ]);

        try {
            $type->delete();
            $this->fail('Assigned badge type deletion should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('badge_type', $exception->errors());
        }

        $this->assertDatabaseHas('badge_types', ['id' => $type->id]);
    }
}
