<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\EventWorkspace;
use App\Filament\Resources\Events\RelationManagers\AttendeeCategoriesRelationManager;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EventModuleNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_module_renders_without_combined_tabs_or_overview_widgets(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $key = array_search(AttendeeCategoriesRelationManager::class, EventResource::getRelations(), true);

        Livewire::withQueryParams(['relation' => (string) $key])
            ->test(EditEvent::class, ['record' => $event->getKey()])
            ->assertSee('Participant Types')
            ->assertDontSee('relationManagerTabs')
            ->assertDontSee('Prepare your event')
            ->assertDontSee('Total Registrations');
    }

    public function test_invalid_relation_does_not_fall_back_to_event_settings(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['relation' => '99999'])
            ->test(EditEvent::class, ['record' => $event->getKey()])
            ->assertStatus(404);
    }

    public function test_existing_manager_links_are_available_to_event_administrator(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $links = collect(EventWorkspace::linksFor($event))->keyBy('label');

        $this->assertTrue($links->has('Participant Types'));
        $this->assertTrue($links->has('Event team'));
        $this->assertTrue($links->has('Event settings'));
    }

    public function test_check_in_modules_follow_configuration_and_preserve_manual_attendance(): void
    {
        $event = $this->event();
        $event->update(['event_type' => 'charity_event', 'registration_is_open' => false,
            'registration_auto_generate_badge' => false, 'session_check_in_enabled' => false]);
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        $labels = fn () => collect(EventWorkspace::linksFor($event->fresh()))->pluck('label');
        $this->assertFalse($labels()->contains('Check-in points'));
        $this->assertFalse($labels()->contains('Check-in records'));

        $event->update(['registration_is_open' => true]);
        $this->assertTrue($labels()->contains('Check-in points'));
        $this->assertTrue($labels()->contains('Check-in records'));

        $event->update(['registration_is_open' => false]);
        $event->attendees()->create(['full_name' => 'Manual participant', 'status' => 'registered']);
        $this->assertTrue($labels()->contains('Check-in points'));
        $this->assertTrue($labels()->contains('Check-in records'));
    }

    public function test_check_in_relation_managers_deny_unassigned_and_gate_only_users(): void
    {
        $event = $this->event();
        foreach ([
            User::factory()->create(['is_super_admin' => false, 'is_gate_staff' => false]),
            User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => true]),
        ] as $user) {
            $this->actingAs($user);
            $this->assertFalse(\App\Filament\Resources\Events\RelationManagers\CheckInPointsRelationManager::canViewForRecord($event, EditEvent::class));
            $this->assertFalse(\App\Filament\Resources\Events\RelationManagers\CheckInsRelationManager::canViewForRecord($event, EditEvent::class));
        }
    }

    public function test_historical_badge_and_registration_modules_remain_visible(): void
    {
        $event = $this->event();
        $event->update(['registration_is_open' => false, 'registration_auto_generate_badge' => false]);
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $labels = fn () => collect(EventWorkspace::linksFor($event->fresh()))->pluck('label');
        $this->assertFalse($labels()->contains('Badge templates'));
        $this->assertFalse($labels()->contains('Badge types'));
        $event->attendees()->create(['full_name' => 'Historical participant', 'status' => 'registered',
            'registration_source' => 'public', 'badge_path' => 'historical/badge.png']);
        $this->assertTrue($labels()->contains('Registration'));
        $this->assertTrue($labels()->contains('Badge templates'));
        $this->assertTrue($labels()->contains('Badge types'));
    }

    private function event(): Event
    {
        return Event::create([
            'organization_id' => Organization::create(['name' => 'Module navigation'])->id,
            'name' => 'Module navigation conference',
            'event_type' => 'conference',
            'registration_is_open' => true,
        ]);
    }
}
