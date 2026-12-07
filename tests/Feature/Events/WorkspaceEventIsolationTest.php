<?php

namespace Tests\Feature\Events;

use App\Exports\AttendeesExport;
use App\Filament\Resources\Attendees\Pages\ListAttendees;
use App\Filament\Resources\Attendees\Pages\ViewAttendee;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspaceEventIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function records(): array
    {
        $org = Organization::create(['name' => 'Workspace isolation']);
        $a = Event::create(['organization_id' => $org->id, 'name' => 'Alpha event', 'status' => Event::STATUS_ACTIVE]);
        $b = Event::create(['organization_id' => $org->id, 'name' => 'Beta event', 'status' => Event::STATUS_ACTIVE]);
        $first = Attendee::create(['event_id' => $a->id, 'full_name' => 'Alpha participant', 'status' => 'registered']);
        $second = Attendee::create(['event_id' => $b->id, 'full_name' => 'Beta participant', 'status' => 'registered']);

        return [$a, $b, $first, $second];
    }

    public function test_super_admin_export_remains_scoped_to_selected_event(): void
    {
        [$a, $b, $first, $second] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        $this->assertSame([$first->id], (new AttendeesExport(null, $a->id))->query()->pluck('attendees.id')->all());
        $this->assertSame([$second->id], (new AttendeesExport('not_checked_in', $b->id))->query()->pluck('attendees.id')->all());
        $this->assertEqualsCanonicalizing([$first->id, $second->id], (new AttendeesExport())->query()->pluck('attendees.id')->all());
    }

    public function test_assigned_manager_cannot_export_other_events(): void
    {
        [$a, $b, $first] = $this->records();
        $user = User::factory()->create(['is_super_admin' => false, 'is_gate_staff' => false]);
        $user->organizations()->attach($a->organization_id, [
            'role' => User::ORGANIZATION_ROLE_MEMBER,
            'status' => User::ORGANIZATION_STATUS_ACTIVE,
            'is_owner' => false,
            'joined_at' => now(),
        ]);
        $user->assignToEvent($a, User::ORGANIZATION_ROLE_EVENT_MANAGER);
        $this->actingAs($user);

        $this->assertSame([$first->id], (new AttendeesExport())->query()->pluck('attendees.id')->all());
        $this->assertSame([], (new AttendeesExport(null, $b->id))->query()->pluck('attendees.id')->all());
    }

    public function test_selected_event_attendee_table_excludes_other_event_records(): void
    {
        [$a, $b, $first, $second] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['event_id' => $a->id])->test(ListAttendees::class)
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second]);
    }

    public function test_attendee_profile_rejects_mismatched_workspace_even_for_super_admin(): void
    {
        [$a, $b, $first, $second] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(ViewAttendee::class, ['record' => $second->id])
            ->assertStatus(404);
    }

    public function test_ticket_type_listing_and_editing_remain_in_selected_event(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $first = \App\Models\TicketType::create(['event_id' => $a->id, 'name' => 'Alpha VIP', 'code' => 'ALPHA', 'price' => 50000, 'currency' => 'TZS', 'is_active' => true, 'is_public' => true]);
        $second = \App\Models\TicketType::create(['event_id' => $b->id, 'name' => 'Beta VIP', 'code' => 'BETA', 'price' => 50000, 'currency' => 'TZS', 'is_active' => true, 'is_public' => true]);

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Resources\TicketTypes\Pages\ListTicketTypes::class)
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second]);

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Resources\TicketTypes\Pages\EditTicketType::class, ['record' => $second->id])
            ->assertStatus(404);
    }

    public function test_merchandise_product_listing_and_editing_remain_in_selected_event(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $first = \App\Models\MerchandiseProduct::create(['event_id' => $a->id, 'name' => 'Alpha shirt', 'slug' => 'alpha-shirt', 'category' => 'clothing', 'price_tzs' => 10000, 'stock_quantity' => 5, 'is_active' => true]);
        $second = \App\Models\MerchandiseProduct::create(['event_id' => $b->id, 'name' => 'Beta shirt', 'slug' => 'beta-shirt', 'category' => 'clothing', 'price_tzs' => 10000, 'stock_quantity' => 5, 'is_active' => true]);

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Resources\MerchandiseProducts\Pages\ListMerchandiseProducts::class)
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second]);

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Resources\MerchandiseProducts\Pages\EditMerchandiseProduct::class, ['record' => $second->id])
            ->assertStatus(404);
    }

    public function test_check_in_station_rejects_switching_to_another_event(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Pages\CheckInStation::class)
            ->assertSet('workspaceEventId', $a->id)
            ->assertSet('eventId', $a->id)
            ->set('eventId', $b->id)
            ->assertStatus(403);
    }

    public function test_ticket_order_listing_excludes_other_events_even_for_super_admin(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $orders = [];
        foreach ([$a, $b] as $event) {
            $orders[] = \App\Models\TicketOrder::create([
                'event_id' => $event->id,
                'order_number' => 'WORKSPACE-ORDER-'.$event->id,
                'buyer_name' => $event->name.' buyer',
                'buyer_phone' => '0711000001',
                'quantity' => 1,
                'subtotal' => 50000,
                'discount_amount' => 0,
                'total' => 50000,
                'currency' => 'TZS',
                'status' => \App\Models\TicketOrder::STATUS_PAID,
                'paid_at' => now(),
            ]);
        }

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Resources\TicketOrders\Pages\ListTicketOrders::class)
            ->assertCanSeeTableRecords([$orders[0]])
            ->assertCanNotSeeTableRecords([$orders[1]]);

        Livewire::withQueryParams(['event_id' => $b->id])
            ->test(\App\Filament\Resources\TicketOrders\Pages\ListTicketOrders::class)
            ->assertCanSeeTableRecords([$orders[1]])
            ->assertCanNotSeeTableRecords([$orders[0]]);
    }

    public function test_communication_center_rejects_switching_workspace_event(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Pages\CommunicationCenter::class)
            ->assertSet('workspaceEventId', $a->id)
            ->assertSet('eventId', $a->id)
            ->set('eventId', $b->id)
            ->assertStatus(403);
    }

    public function test_badge_overview_rejects_other_event_download_and_bulk_generation(): void
    {
        [$a, $b, $first, $second] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Pages\BadgeOverview::class)
            ->assertSet('eventId', $a->id)
            ->assertSee($first->full_name)
            ->assertDontSee($second->full_name)
            ->call('downloadBadge', $second->id, 'pdf')
            ->assertStatus(404);

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Pages\BadgeOverview::class)
            ->set('selectedAttendees', [(string) $second->id])
            ->call('generateSelectedBadges', $a->id)
            ->assertStatus(403);
    }

    public function test_badge_print_station_ignores_cross_event_attendee_and_event_switch(): void
    {
        [$a, $b, $first, $second] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        Livewire::withQueryParams(['event_id' => $a->id, 'attendee' => $second->id])
            ->test(\App\Filament\Pages\BadgePrintStation::class)
            ->assertSet('workspaceEventId', $a->id)
            ->assertSet('eventId', $a->id)
            ->assertSet('attendeeId', null)
            ->assertDontSee($second->full_name)
            ->set('eventId', $b->id)
            ->assertSet('eventId', $a->id);
    }

    public function test_merchandise_orders_remain_in_selected_event(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        $orders = [];
        foreach ([$a, $b] as $event) {
            $product = \App\Models\MerchandiseProduct::create([
                'event_id' => $event->id, 'name' => 'Mug', 'slug' => 'mug',
                'price_tzs' => 10000, 'stock_quantity' => 5, 'is_active' => true,
            ]);
            $orders[] = \App\Models\MerchandiseOrder::create([
                'event_id' => $event->id, 'merchandise_product_id' => $product->id,
                'public_token' => \Illuminate\Support\Str::random(48),
                'order_number' => 'SHOP-'.$event->id, 'buyer_name' => $event->name.' buyer',
                'buyer_phone' => '255700000000', 'quantity' => 1,
                'unit_price_tzs' => 10000, 'total_tzs' => 10000,
                'status' => 'paid', 'fulfillment_status' => 'not_ready',
                'expires_at' => now()->addMinutes(10),
            ]);
        }

        foreach ([[$a, $orders[0], $orders[1]], [$b, $orders[1], $orders[0]]] as [$event, $allowed, $denied]) {
            Livewire::withQueryParams(['event_id' => $event->id])
                ->test(\App\Filament\Resources\MerchandiseOrders\Pages\ListMerchandiseOrders::class)
                ->assertCanSeeTableRecords([$allowed])
                ->assertCanNotSeeTableRecords([$denied]);
        }
    }

    public function test_certificate_manager_rejects_download_and_revocation_from_another_event(): void
    {
        [$a, $b, $first, $second] = $this->records();
        $user = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]);
        $this->actingAs($user);
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['app.url' => 'https://events.example.com']);
        foreach ([$a, $b] as $event) {
            app(\App\Services\EventCertificateAccess::class)->configure($user, $event->id, true, 'checked_in');
        }
        $second->update(['status' => 'checked_in']);
        $template = $b->certificateTemplates()->create([
            'name' => 'Participation', 'width' => 1123, 'height' => 794,
            'definition' => ['version' => 1, 'background_color' => '#FFFFFF', 'elements' => array_map(
                fn ($type) => ['type' => $type, 'x' => 20, 'y' => 20, 'width' => 100, 'height' => 100,
                    'font_size' => 20, 'color' => '#161943', 'font_family' => 'brand', 'font_weight' => 400,
                    'font_style' => 'normal', 'text_align' => 'center', 'line_height' => 1.2],
                ['attendee_name', 'certificate_number', 'qr']
            )],
        ]);
        app(\App\Services\EventCertificatePublishing::class)->publish($user, $b->id, $template->id);
        $certificate = app(\App\Services\EventCertificateIssuance::class)->prepare($user, $b->id, $second->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $b->id, $certificate->id);

        Livewire::test(\App\Filament\Resources\Events\Pages\EventCertificateManager::class, ['record' => $a->id])
            ->call('download', $issued->id)->assertStatus(404);
        Livewire::test(\App\Filament\Resources\Events\Pages\EventCertificateManager::class, ['record' => $a->id])
            ->call('beginRevocation', $issued->id)->assertStatus(404);
        $this->assertSame('issued', $issued->fresh()->status);
    }

    public function test_finance_statement_excludes_other_event_payouts(): void
    {
        [$a, $b] = $this->records();
        $user = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]);
        $this->actingAs($user);
        foreach ([[$a, 'ALPHA-PAYOUT', 12000], [$b, 'BETA-PAYOUT', 99000]] as [$event, $reference, $amount]) {
            \App\Models\EventPayoutRequest::create([
                'event_id' => $event->id, 'requested_by' => $user->id,
                'reference' => $reference, 'amount' => $amount, 'currency' => 'TZS',
                'destination_type' => 'bank', 'destination_details' => 'Synthetic test destination',
            ]);
        }
        $service = app(\App\Services\EventFinanceStatementService::class);
        $alpha = collect($service->rows($a, $user))->flatten()->all();
        $beta = collect($service->rows($b, $user))->flatten()->all();

        $this->assertContains('ALPHA-PAYOUT', $alpha);
        $this->assertNotContains('BETA-PAYOUT', $alpha);
        $this->assertContains('BETA-PAYOUT', $beta);
        $this->assertNotContains('ALPHA-PAYOUT', $beta);
        $this->assertContains($a->name, $alpha);
        $this->assertNotContains($b->name, $alpha);
    }

    public function test_performance_report_counts_only_selected_event_attendees(): void
    {
        [$a, $b] = $this->records();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        Attendee::create(['event_id' => $b->id, 'full_name' => 'Extra Beta participant', 'status' => 'registered']);

        foreach ([[$a, 1], [$b, 2]] as [$event, $expected]) {
            $page = new \App\Filament\Resources\Events\Pages\EventPerformanceReport();
            $page->mount($event->id);
            $section = collect($page->sections())->firstWhere('title', 'Registration and attendance');
            $this->assertNotNull($section);
            $this->assertSame(['Attendee records (all statuses)', $expected], $section['rows'][0]);
            $this->assertSame(['Eligible attendee records', $expected], $section['rows'][1]);
        }
    }

    public function test_print_station_preserves_ineligible_badge_status(): void
    {
        [$a, $b, $first, $second] = $this->records();

        $this->actingAs(User::factory()->create([
            'is_super_admin' => true,
            'is_gate_staff' => false,
        ]));

        $first->update(['status' => 'pending_approval']);

        $before = $first->fresh()->badge_status;

        $this->mock(\App\Services\BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Pages\BadgePrintStation::class)
            ->call('generateBadge', $first->id)
            ->assertNotified('Badge generation unavailable');

        $this->assertSame(
            $before,
            $first->fresh()->badge_status
        );
    }

    public function test_print_station_rejects_missing_generated_output(): void
    {
        [$a, $b, $first, $second] = $this->records();

        $this->actingAs(User::factory()->create([
            'is_super_admin' => true,
            'is_gate_staff' => false,
        ]));

        $first->update([
            'status' => 'registered',
            'registration_source' => 'manual',
            'badge_path' => null,
        ]);

        $this->mock(\App\Services\BadgeGenerationService::class)
            ->shouldReceive('generateForAttendee')
            ->once()
            ->andReturnNull();

        Livewire::withQueryParams(['event_id' => $a->id])
            ->test(\App\Filament\Pages\BadgePrintStation::class)
            ->call('generateBadge', $first->id)
            ->assertNotified('Badge generation failed');

        $this->assertFalse(
            $first->fresh()->badgeSvgExists()
        );
    }

}
