<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Services\EventWorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use ReflectionMethod;
use Tests\TestCase;

class EventWorkspaceSidebarRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_nested_routes_highlight_only_their_parent_menu(): void
    {
        $method = new ReflectionMethod(EventWorkspaceNavigation::class, 'isActiveLink');
        $cases = [
            'Attendees' => ['attendees.view', 'attendees.edit', 'attendees.create', 'attendees.import', 'attendees.qr-code'],
            'Ticket types' => ['ticket-types.create', 'ticket-types.edit'],
            'Shop products' => ['merchandise-products.create', 'merchandise-products.edit'],
            'Event communication records' => ['events.communication-create', 'events.communication-edit'],
            'Badge templates' => ['badge-templates.design', 'badge-templates.preview'],
            'Ticket templates' => ['events.ticket-template-designer'],
            'Payments' => ['payments.view'],
            'Certificates' => ['events.certificate-designer', 'events.certificate-report'],
        ];

        foreach ($cases as $label => $routes) {
            foreach ($routes as $route) {
                $name = 'filament.admin.resources.'.$route;
                foreach (array_keys($cases) as $candidate) {
                    $this->assertSame($candidate === $label, $method->invoke(null, $candidate, ['url' => 'https://example.invalid/unrelated'], $name));
                }
            }
        }
    }

    public function test_event_relation_tabs_remain_distinct(): void
    {
        $request = Request::create('/admin/events/1/edit?relation=2');
        $this->app->instance('request', $request);
        $method = new ReflectionMethod(EventWorkspaceNavigation::class, 'isActiveLink');
        $route = 'filament.admin.resources.events.edit';
        $this->assertTrue($method->invoke(null, 'Participant Types', ['url' => $request->url().'?relation=2', 'relation' => '2'], $route));
        $this->assertFalse($method->invoke(null, 'Event settings', ['url' => $request->url()], $route));
    }

    public function test_gate_staff_cannot_receive_contextual_sidebar(): void
    {
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => true]));
        $this->assertTrue(EventWorkspaceNavigation::build());
    }

    public function test_unassigned_event_does_not_receive_contextual_sidebar(): void
    {
        $organization = Organization::create(['name' => 'Sidebar isolation']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Restricted event', 'status' => Event::STATUS_ACTIVE]);
        $this->actingAs(User::factory()->create(['is_super_admin' => false, 'is_gate_staff' => false]));
        $this->bindRoute('attendees.create', '/admin/attendees/create?event_id='.$event->id, 'admin/attendees/create');
        $this->assertTrue(EventWorkspaceNavigation::build());
    }

    public function test_missing_record_does_not_fall_back_to_requested_event_context(): void
    {
        $organization = Organization::create(['name' => 'Sidebar missing record']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Allowed event', 'status' => Event::STATUS_ACTIVE]);
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $this->bindRoute('attendees.qr-code', '/admin/attendees/999999/qr-code?event_id='.$event->id, 'admin/attendees/{record}/qr-code');
        $this->assertTrue(EventWorkspaceNavigation::build());
    }

    public function test_existing_record_rejects_mismatched_event_context(): void
    {
        $organization = Organization::create(['name' => 'Sidebar context mismatch']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Actual event', 'status' => Event::STATUS_ACTIVE]);
        $other = Event::create(['organization_id' => $organization->id, 'name' => 'Other event', 'status' => Event::STATUS_ACTIVE]);
        $attendee = \App\Models\Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee', 'phone' => '255700000001']);
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $this->bindRoute('attendees.qr-code', '/admin/attendees/'.$attendee->id.'/qr-code?event_id='.$other->id, 'admin/attendees/{record}/qr-code');
        $this->assertTrue(EventWorkspaceNavigation::build());
    }

    public function test_qr_page_rejects_mismatched_event_id_and_preserves_editor_return_url(): void
    {
        $organization = Organization::create(['name' => 'QR page context']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Actual event', 'status' => Event::STATUS_ACTIVE]);
        $other = Event::create(['organization_id' => $organization->id, 'name' => 'Other event', 'status' => Event::STATUS_ACTIVE]);
        $attendee = \App\Models\Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee', 'phone' => '255700000002']);
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $resource = \App\Filament\Resources\Attendees\AttendeeResource::class;
        $this->get($resource::getUrl('qr-code', ['record' => $attendee, 'event_id' => $other->id]))->assertNotFound();
        $this->get($resource::getUrl('qr-code', ['record' => $attendee, 'event_id' => $event->id]))
            ->assertOk()
            ->assertSee($resource::getUrl('edit', ['record' => $attendee, 'event_id' => $event->id]));
    }

    public function test_qr_page_returns_check_in_officer_to_read_only_attendee_profile(): void
    {
        $organization = Organization::create(['name' => 'QR officer context']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Assigned event', 'status' => Event::STATUS_ACTIVE]);
        $user = User::factory()->create(['is_super_admin' => false, 'is_gate_staff' => false]);
        $organization->users()->attach($user->id, [
            'role' => User::ORGANIZATION_ROLE_CHECK_IN_OFFICER,
            'status' => User::ORGANIZATION_STATUS_ACTIVE,
            'is_owner' => false,
            'joined_at' => now(),
        ]);
        $event->assignUser($user, User::ORGANIZATION_ROLE_CHECK_IN_OFFICER);
        $attendee = \App\Models\Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee', 'phone' => '255700000003']);
        $this->actingAs($user);
        $resource = \App\Filament\Resources\Attendees\AttendeeResource::class;
        $this->assertTrue($resource::canViewQrCode($attendee));
        $this->assertTrue($resource::canView($attendee));
        $this->assertFalse($resource::canEdit($attendee));
        $this->get($resource::getUrl('qr-code', ['record' => $attendee, 'event_id' => $event->id]))
            ->assertOk()
            ->assertSee($resource::getUrl('view', ['record' => $attendee, 'event_id' => $event->id]));
    }

    public function test_payment_record_resolves_authorized_event_context(): void
    {
        $organization = Organization::create([
            'name' => 'Payment sidebar context',
        ]);

        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Payment workspace event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $payment = \App\Models\Payment::create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'reference' => 'SIDEBAR-PAYMENT-001',
            'amount' => 50000,
            'currency' => 'TZS',
            'status' => \App\Models\Payment::STATUS_COMPLETED,
        ]);

        $this->actingAs(User::factory()->create([
            'is_super_admin' => true,
            'is_gate_staff' => false,
        ]));

        $this->bindRoute(
            'payments.view',
            '/admin/payments/'.$payment->id,
            'admin/payments/{record}'
        );

        $this->assertInstanceOf(
            \Filament\Navigation\NavigationBuilder::class,
            EventWorkspaceNavigation::build()
        );
    }

    public function test_payment_record_rejects_invalid_event_context(): void
    {
        $organization = Organization::create([
            'name' => 'Payment context isolation',
        ]);

        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Actual payment event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $other = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Different payment event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $payment = \App\Models\Payment::create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'reference' => 'SIDEBAR-PAYMENT-002',
            'amount' => 50000,
            'currency' => 'TZS',
            'status' => \App\Models\Payment::STATUS_COMPLETED,
        ]);

        $this->actingAs(User::factory()->create([
            'is_super_admin' => true,
            'is_gate_staff' => false,
        ]));

        foreach ([
            'event_id='.$other->id,
            'event_id=invalid',
            'event_id[]=1',
        ] as $query) {
            $this->bindRoute(
                'payments.view',
                '/admin/payments/'.$payment->id.'?'.$query,
                'admin/payments/{record}'
            );

            $this->assertTrue(EventWorkspaceNavigation::build());
        }
    }

    private function bindRoute(string $name, string $uri, string $pattern): void
    {
        $request = Request::create($uri);
        $route = new Route(['GET'], $pattern, fn () => null);
        $route->name('filament.admin.resources.'.$name);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
    }
}
