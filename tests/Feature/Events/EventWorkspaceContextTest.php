<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EventWorkspace;
use App\Filament\Resources\Events\RelationManagers\DaysRelationManager;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Widgets\DashboardEventSwitcher;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EventWorkspaceContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_switcher_only_lists_authorized_events_and_rechecks_assignments(): void
    {
        [$selected, $other, $foreign] = $this->events();
        $user = User::factory()->create();
        $user->organizations()->attach($selected->organization_id, [
            'role' => User::ORGANIZATION_ROLE_MEMBER,
            'status' => User::ORGANIZATION_STATUS_ACTIVE,
        ]);
        $user->assignToEvent($selected, User::ORGANIZATION_ROLE_EVENT_MANAGER);
        $user->assignToEvent($other, User::ORGANIZATION_ROLE_EVENT_MANAGER);
        $this->actingAs($user);

        $firstUrl = EventResource::getUrl('workspace', ['record' => $selected]);
        $secondUrl = EventResource::getUrl('workspace', ['record' => $other]);
        $this->get($firstUrl)->assertOk()
            ->assertSee('Switch event')
            ->assertSee($other->name)
            ->assertDontSee($foreign->name);

        $switcher = Livewire::test(DashboardEventSwitcher::class, ['currentEventId' => $selected->id]);
        $switcher->call('openEvent', (string) $other->id)->assertRedirect($secondUrl);

        $switcher = Livewire::test(DashboardEventSwitcher::class, ['currentEventId' => $selected->id]);
        $user->suspendEventAssignment($other);
        $switcher->call('openEvent', (string) $other->id)->assertNotFound();
        $this->get($secondUrl)->assertNotFound();
        $user->organizations()->updateExistingPivot($selected->organization_id, ['status' => User::ORGANIZATION_STATUS_SUSPENDED]);
        $this->get($firstUrl)->assertForbidden();
    }

    public function test_workspace_metrics_stay_with_the_selected_event(): void
    {
        [$selected, $other, $foreign] = $this->events();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]));
        foreach ([$selected, $other, $other, $foreign] as $event) {
            Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic participant', 'status' => 'registered']);
        }

        $first = Livewire::test(EventWorkspace::class, ['record' => $selected->id])->instance();
        $second = Livewire::test(EventWorkspace::class, ['record' => $other->id])->instance();

        $this->assertSame(1, collect($first->metrics())->firstWhere('label', 'Attendees')['value']);
        $this->assertSame(2, collect($second->metrics())->firstWhere('label', 'Attendees')['value']);
    }

    public function test_gate_flag_overrides_super_admin_for_workspace_and_payments(): void
    {
        [$selected] = $this->events();
        $user = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => true]);
        $this->actingAs($user);

        $this->assertFalse(DashboardEventSwitcher::canView());
        $this->assertFalse(EventWorkspace::authorizedEvents($user)->exists());
        $this->assertFalse(PaymentResource::canViewAny());
    }

    public function test_workspace_payment_list_and_record_keep_selected_event_context(): void
    {
        [$selected, $other] = $this->events();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]));
        $first = $this->payment($selected, 'PAY-WORKSPACE-FIRST', 127);
        $second = $this->payment($other, 'PAY-WORKSPACE-SECOND', 554);

        $links = collect(EventWorkspace::linksFor($selected))->keyBy('label');
        $this->assertSame(PaymentResource::getUrl('index', ['event_id' => $selected->id]), $links->get('Payments')['url'] ?? null);

        Livewire::withQueryParams(['event_id' => $selected->id])->test(ListPayments::class)
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second])
            ->assertSee(PaymentResource::getUrl('view', ['record' => $first, 'event_id' => $selected->id]), false)
            ->assertSee('127.00')
            ->assertDontSee('681.00');

        $this->get(PaymentResource::getUrl('view', ['record' => $first, 'event_id' => $selected->id]))->assertOk();
        $this->get(PaymentResource::getUrl('view', ['record' => $second, 'event_id' => $selected->id]))->assertNotFound();
    }

    public function test_report_viewer_can_open_workspace_but_cannot_open_workspace_payments(): void
    {
        [$selected] = $this->events();
        $user = User::factory()->create();
        $user->organizations()->attach($selected->organization_id, [
            'role' => User::ORGANIZATION_ROLE_MEMBER,
            'status' => User::ORGANIZATION_STATUS_ACTIVE,
        ]);
        $user->assignToEvent($selected, User::ORGANIZATION_ROLE_REPORT_VIEWER);
        $payment = $this->payment($selected, 'PAY-REPORT-VIEWER', 127);
        $this->actingAs($user);

        $this->get(EventResource::getUrl('workspace', ['record' => $selected]))->assertOk();
        $this->get(PaymentResource::getUrl('index', ['event_id' => $selected->id]))->assertForbidden();
        $this->get(PaymentResource::getUrl('view', ['record' => $payment, 'event_id' => $selected->id]))->assertForbidden();
        $this->get(PaymentResource::getUrl('index'))->assertForbidden();
        $this->get(PaymentResource::getUrl('view', ['record' => $payment]))->assertNotFound();
    }

    public function test_event_days_direct_link_matches_configuration_and_keeps_history(): void
    {
        [$selected] = $this->events();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]));
        $relation = array_search(DaysRelationManager::class, EventResource::getRelations(), true);
        $url = EventResource::getUrl('edit', ['record' => $selected, 'relation' => $relation]);

        $this->get($url)->assertNotFound();
        $selected->days()->create(['name' => 'Historical day', 'event_date' => '2026-12-01']);
        $this->assertContains('Event days', array_column(EventWorkspace::linksFor($selected), 'label'));
        $this->get($url)->assertOk();
    }

    private function events(): array
    {
        $organization = Organization::create(['name' => 'Workspace organization']);
        $foreign = Organization::create(['name' => 'Foreign organization']);

        return [
            Event::create(['organization_id' => $organization->id, 'name' => 'Selected event']),
            Event::create(['organization_id' => $organization->id, 'name' => 'Second allowed event']),
            Event::create(['organization_id' => $foreign->id, 'name' => 'Foreign workspace event']),
        ];
    }

    private function payment(Event $event, string $reference, int $amount): Payment
    {
        return Payment::create([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'reference' => $reference,
            'amount' => $amount,
            'currency' => 'TZS',
            'status' => Payment::STATUS_COMPLETED,
        ]);
    }
}
