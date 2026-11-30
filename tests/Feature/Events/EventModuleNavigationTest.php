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
