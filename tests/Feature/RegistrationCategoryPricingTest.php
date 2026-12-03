<?php

namespace Tests\Feature;

use App\Models\AttendeeCategory;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentService;
use App\Services\RegistrationCommunicationEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationCategoryPricingTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $mode = 'category'): Event
    {
        config(['registration.category_pricing_enabled' => true]);
        $organization = Organization::create(['name' => 'Pricing test organization']);
        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Pricing conference',
            'event_type' => 'conference',
            'venue' => 'Test venue',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
            'status' => Event::STATUS_ACTIVE,
            'registration_is_open' => true,
            'registration_requires_approval' => false,
            'registration_waitlist_enabled' => false,
            'registration_show_phone' => false,
            'registration_show_email' => false,
            'registration_show_organization' => false,
            'registration_show_position' => false,
            'registration_show_category' => true,
            'registration_require_category' => false,
            'registration_show_badge_type' => false,
            'registration_auto_generate_badge' => false,
            'registration_sms_enabled' => false,
            'registration_email_enabled' => false,
            'registration_whatsapp_enabled' => false,
        ]);
        $event->paymentSetting()->updateOrCreate([], [
            'payments_enabled' => true,
            'registration_fee' => '50000.00',
            'registration_pricing_mode' => $mode,
            'currency' => 'TZS',
            'block_check_in_if_unpaid' => true,
        ]);
        PaymentGateway::create([
            'organization_id' => $organization->id,
            'name' => 'Test gateway',
            'code' => 'selcom',
            'environment' => 'sandbox',
            'is_enabled' => true,
            'is_default' => true,
        ]);

        return $event;
    }

    private function category(Event $event, string $name, ?string $fee, bool $public = true): AttendeeCategory
    {
        return $event->attendeeCategories()->create([
            'name' => $name,
            'is_active' => true,
            'is_public' => $public,
            'registration_fee_override' => $fee,
        ]);
    }

    public function test_paid_category_uses_server_price_and_preserves_payment_on_retry(): void
    {
        $event = $this->event();
        $category = $this->category($event, 'Student', '20000.00');
        $this->post(route('public.registration.store', $event->slug), [
            'full_name' => 'Student participant',
            'category_id' => $category->id,
            'amount' => 1,
            'currency' => 'USD',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $attendee = $event->attendees()->sole();
        $this->assertSame('20000.00', $attendee->registration_fee_snapshot);
        $this->assertSame('TZS', $attendee->registration_currency_snapshot);
        $this->assertNotNull($attendee->registration_price_locked_at);
        $payment = Payment::where('attendee_id', $attendee->id)->sole();
        $this->assertSame('20000.00', $payment->amount);
        $this->assertSame('TZS', $payment->currency);
        $this->assertFalse(app(RegistrationCommunicationEligibility::class)->allows($attendee));
        $category->update(['registration_fee_override' => '30000.00']);
        $event->paymentSetting()->update(['registration_fee' => '75000.00']);
        $retry = app(PaymentService::class)->createForAttendee($attendee->fresh());
        $this->assertSame($payment->id, $retry->id);
        $this->assertSame('20000.00', $retry->amount);
        $payment->update(['status' => Payment::STATUS_COMPLETED, 'paid_at' => now()]);
        $this->assertTrue(app(RegistrationCommunicationEligibility::class)->allows($attendee->fresh()));
    }

    public function test_complimentary_category_does_not_create_payment(): void
    {
        $event = $this->event();
        $category = $this->category($event, 'Speaker', '0.00');
        $this->post(route('public.registration.store', $event->slug), [
            'full_name' => 'Speaker participant',
            'category_id' => $category->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $attendee = $event->attendees()->sole();
        $this->assertSame('0.00', $attendee->registration_fee_snapshot);
        $this->assertFalse(Payment::where('attendee_id', $attendee->id)->exists());
        $this->assertTrue(app(RegistrationCommunicationEligibility::class)->allows($attendee));
    }

    public function test_public_page_lists_only_active_public_categories_and_their_fees(): void
    {
        $event = $this->event();
        $this->category($event, 'Public Standard Example', null);
        $this->category($event, 'Public Student Example', '25000.00');
        $this->category($event, 'Public Complimentary Example', '0.00');
        $this->category($event, 'Private Staff Example', '0.00', false);
        $this->category($event, 'Inactive Delegate Example', '100000.00')->update(['is_active' => false]);

        $this->get(route('public.registration.show', $event->slug))
            ->assertOk()
            ->assertSee('Public Standard Example')
            ->assertSee('Public Student Example')
            ->assertSee('Public Complimentary Example')
            ->assertSee('50,000.00')
            ->assertSee('25,000.00')
            ->assertSee('Complimentary')
            ->assertDontSee('Private Staff Example')
            ->assertDontSee('Inactive Delegate Example');
    }

    public function test_one_public_link_supports_multiple_registration_prices(): void
    {
        $event = $this->event();
        foreach ([
            ['Standard', null, '50000.00'],
            ['Student', '25000.00', '25000.00'],
            ['VIP', '100000.00', '100000.00'],
            ['General', '0.00', '0.00'],
        ] as [$name, $override, $expected]) {
            $category = $this->category($event, $name, $override);
            $this->post(route('public.registration.store', $event->slug), [
                'full_name' => $name.' public participant',
                'category_id' => $category->id,
            ])->assertSessionHasNoErrors()->assertRedirect();

            $attendee = $event->attendees()->where('category_id', $category->id)->sole();
            $this->assertSame($expected, $attendee->registration_fee_snapshot);
            $payments = Payment::where('attendee_id', $attendee->id);
            if ($expected === '0.00') {
                $this->assertFalse($payments->exists());
            } else {
                $this->assertSame($expected, $payments->sole()->amount);
            }
        }
    }

    public function test_missing_or_private_category_is_rejected(): void
    {
        $event = $this->event();
        $private = $this->category($event, 'Staff', '0.00', false);
        $url = route('public.registration.store', $event->slug);
        $this->post($url, ['full_name' => 'Missing category'])->assertSessionHasErrors('category_id');
        $this->post($url, ['full_name' => 'Private category', 'category_id' => $private->id])->assertSessionHasErrors('category_id');
        $this->assertSame(0, $event->attendees()->count());
    }

    public function test_fixed_pricing_ignores_category_override(): void
    {
        $event = $this->event('fixed');
        $category = $this->category($event, 'Student', '20000.00');
        $this->post(route('public.registration.store', $event->slug), [
            'full_name' => 'Fixed fee participant',
            'category_id' => $category->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $attendee = $event->attendees()->sole();
        $this->assertSame('50000.00', $attendee->registration_fee_snapshot);
        $this->assertSame('50000.00', Payment::where('attendee_id', $attendee->id)->sole()->amount);
    }

    public function test_disabled_rollout_blocks_category_registration(): void
    {
        $event = $this->event();
        $category = $this->category($event, 'Student', '20000.00');
        config(['registration.category_pricing_enabled' => false]);
        $this->post(route('public.registration.store', $event->slug), [
            'full_name' => 'Disabled rollout participant',
            'category_id' => $category->id,
        ])->assertSessionHasErrors('category_id');
        $this->assertSame(0, $event->attendees()->count());
    }

    private function registeredParticipant(Event $event, string $fee): \App\Models\Attendee
    {
        $category = $this->category($event, 'Test participant', $fee);
        $this->post(route('public.registration.store', $event->slug), [
            'full_name' => 'Test participant',
            'category_id' => $category->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $event->attendees()->sole();
    }

    public function test_paid_check_in_requires_completed_registration_payment(): void
    {
        $event = $this->event();
        $attendee = $this->registeredParticipant($event, '20000.00');
        $payment = Payment::where('attendee_id', $attendee->id)->sole();
        $this->actingAs(\App\Models\User::factory()->create(['is_super_admin' => true]));
        $service = app(\App\Services\CheckInService::class);

        foreach ([Payment::STATUS_PENDING, Payment::STATUS_FAILED] as $status) {
            $payment->update(['status' => $status]);
            $result = $service->checkIn($attendee);
            $this->assertFalse($result['success']);
            $this->assertSame('payment_required', $result['status']);
            $this->assertFalse($attendee->checkIns()->exists());
        }

        $payment->update(['status' => Payment::STATUS_COMPLETED, 'paid_at' => now()]);
        $result = $service->checkIn($attendee, method: 'qr');
        $this->assertTrue($result['success']);
        $this->assertSame('checked_in', $result['status']);
        $this->assertSame(1, $attendee->checkIns()->count());
    }

    public function test_complimentary_check_in_respects_registration_status(): void
    {
        $event = $this->event();
        $attendee = $this->registeredParticipant($event, '0.00');
        $this->actingAs(\App\Models\User::factory()->create(['is_super_admin' => true]));
        $service = app(\App\Services\CheckInService::class);

        foreach (['pending_approval', 'waitlisted', 'rejected', 'cancelled'] as $status) {
            $attendee->update(['status' => $status]);
            $result = $service->checkIn($attendee);
            $this->assertFalse($result['success']);
            $this->assertSame('attendee_not_eligible', $result['status']);
            $this->assertFalse($attendee->checkIns()->exists());
        }

        $attendee->update(['status' => 'registered']);
        $this->assertTrue($service->checkIn($attendee)['success']);
        $this->assertSame(1, $attendee->checkIns()->count());
    }

    public function test_badge_job_blocks_unpaid_and_releases_after_payment(): void
    {
        $event = $this->event();
        $attendee = $this->registeredParticipant($event, '20000.00');
        $event->update(['registration_auto_generate_badge' => true]);
        $payment = Payment::where('attendee_id', $attendee->id)->sole();
        $badges = \Mockery::mock(\App\Services\BadgeGenerationService::class);
        $badges->shouldReceive('generateForAttendee')->once()
            ->with(\Mockery::on(fn ($record) => $record->id === $attendee->id
                && $payment->fresh()->isCompleted()))
            ->andReturn('test-badge.svg');
        $job = new \App\Jobs\GeneratePublicRegistrationBadge($attendee->id);

        $job->handle($badges);
        $payment->update(['status' => Payment::STATUS_FAILED]);
        $job->handle($badges);
        $payment->update(['status' => Payment::STATUS_COMPLETED, 'paid_at' => now()]);
        $job->handle($badges);
    }

    public function test_complimentary_badge_job_respects_approval(): void
    {
        $event = $this->event();
        $attendee = $this->registeredParticipant($event, '0.00');
        $event->update(['registration_auto_generate_badge' => true]);
        $badges = \Mockery::mock(\App\Services\BadgeGenerationService::class);
        $badges->shouldReceive('generateForAttendee')->once()
            ->with(\Mockery::on(fn ($record) => $record->id === $attendee->id && $record->isApproved()))
            ->andReturn('test-badge.svg');
        $job = new \App\Jobs\GeneratePublicRegistrationBadge($attendee->id);

        foreach (['pending_approval', 'waitlisted', 'rejected', 'cancelled'] as $status) {
            $attendee->update(['status' => $status]);
            $job->handle($badges);
        }

        $attendee->update(['status' => 'registered']);
        $job->handle($badges);
    }

    public function test_financial_report_preserves_fees_and_isolates_overpayments_and_currencies(): void
    {
        $event = $this->event();
        $category = $this->category($event, 'Students', '20000.00');
        foreach (['Paid student', 'Unpaid student', 'Cancelled student', 'Legacy student', 'Failed student'] as $name) {
            $this->post(route('public.registration.store', $event->slug), [
                'full_name' => $name, 'category_id' => $category->id,
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        $attendees = $event->attendees()->get()->keyBy('full_name');
        $paid = Payment::where('attendee_id', $attendees['Paid student']->id)->sole();
        $paid->update(['status' => Payment::STATUS_COMPLETED, 'amount' => '30000.00']);
        $foreign = $paid->replicate();
        $foreign->forceFill(['reference' => 'TEST-USD-REPORT', 'currency' => 'USD', 'amount' => '10.00'])->save();
        $attendees['Cancelled student']->update(['status' => 'cancelled']);
        $attendees['Legacy student']->forceFill([
            'registration_fee_snapshot' => null,
            'registration_currency_snapshot' => null,
            'registration_price_locked_at' => null,
        ])->save();
        Payment::where('attendee_id', $attendees['Failed student']->id)->update(['status' => Payment::STATUS_FAILED]);
        $category->update(['registration_fee_override' => '90000.00']);

        $admin = \App\Models\User::factory()->create(['is_super_admin' => true]);
        $rows = collect(app(\App\Services\RegistrationCategoryFinancialReport::class)->rows($event, $admin))->keyBy('currency');
        $this->assertCount(3, $rows);
        $this->assertSame(4, $rows['TZS']['registered']);
        $this->assertSame(1, $rows['TZS']['paid']);
        $this->assertSame(2, $rows['TZS']['unpaid']);
        $this->assertSame(6000000, $rows['TZS']['expected_cents']);
        $this->assertSame(3000000, $rows['TZS']['completed_cents']);
        $this->assertSame(4000000, $rows['TZS']['outstanding_cents']);
        $this->assertSame(1000, $rows['USD']['completed_cents']);
        $this->assertSame(0, $rows['USD']['registered']);
        $this->assertSame(1, $rows['Unknown']['unknown_price']);
        $this->assertSame(0, $rows['Unknown']['expected_cents']);
    }

    public function test_financial_report_counts_complimentary_attendees_without_debt(): void
    {
        $event = $this->event();
        $this->registeredParticipant($event, '0.00');
        $admin = \App\Models\User::factory()->create(['is_super_admin' => true]);
        $rows = app(\App\Services\RegistrationCategoryFinancialReport::class)->rows($event, $admin);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['registered']);
        $this->assertSame(1, $rows[0]['complimentary']);
        $this->assertSame(0, $rows[0]['expected_cents']);
        $this->assertSame(0, $rows[0]['completed_cents']);
        $this->assertSame(0, $rows[0]['outstanding_cents']);
    }

    public function test_registration_financial_report_requires_finance_permission_not_general_report_access(): void
    {
        $event = $this->event();
        $service = app(\App\Services\RegistrationCategoryFinancialReport::class);
        $manager = \App\Models\User::factory()->create(['is_super_admin' => false, 'is_gate_staff' => false]);
        $manager->organizations()->attach($event->organization_id, [
            'role' => \App\Models\User::ORGANIZATION_ROLE_MEMBER,
            'status' => \App\Models\User::ORGANIZATION_STATUS_ACTIVE,
            'is_owner' => false,
        ]);
        $manager->assignToEvent($event, \App\Models\User::ORGANIZATION_ROLE_EVENT_MANAGER);
        $this->actingAs($manager);
        $this->assertTrue($event->canViewReportsBy($manager));
        $this->assertFalse($service::canView($event, $manager));
        $page = new \App\Filament\Resources\Events\Pages\EventWorkspace();
        $page->mount($event->id);
        $this->assertNull($page->registrationMetrics());
        $this->assertContains('Attendees', array_column($page->metrics(), 'label'));

        try {
            $service->rows($event, $manager);
            $this->fail('General report permission exposed registration finances.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $manager->organizations()->updateExistingPivot($event->organization_id, [
            'role' => \App\Models\User::ORGANIZATION_ROLE_ADMIN,
        ]);
        $manager->refresh();
        $this->assertTrue($service::canView($event, $manager));
        $this->assertIsArray($service->rows($event, $manager));

        $manager->organizations()->updateExistingPivot($event->organization_id, [
            'status' => \App\Models\User::ORGANIZATION_STATUS_SUSPENDED,
        ]);
        $manager->refresh();
        $this->assertFalse($service::canView($event, $manager));
    }

    public function test_financial_report_denies_unassigned_user(): void
    {
        $event = $this->event();
        $user = \App\Models\User::factory()->create(['is_super_admin' => false]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Services\RegistrationCategoryFinancialReport::class)->rows($event, $user);
    }
    public function test_badge_download_requires_approval_and_matching_frozen_payment(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('badges');
        $event = $this->event();
        $attendee = $this->registeredParticipant($event, '20000.00');
        $path = 'events/'.$event->id.'/badges/png/attendee-'.$attendee->id.'-participant.png';
        $attendee->forceFill(['badge_path' => $path])->save();
        \Illuminate\Support\Facades\Storage::disk('public')->put($path, 'badge content');
        $url = route('public.attendees.badge', ['token' => $attendee->public_token]);
        $payment = Payment::where('attendee_id', $attendee->id)->sole();

        $this->get($url)->assertForbidden();
        $payment->update(['status' => Payment::STATUS_COMPLETED, 'amount' => '10000.00', 'paid_at' => now()]);
        $this->get($url)->assertForbidden();
        $payment->update(['amount' => '20000.00', 'currency' => 'USD']);
        $this->get($url)->assertForbidden();
        $payment->update(['currency' => 'TZS']);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $attendee->update(['status' => 'cancelled']);
        $this->get($url)->assertForbidden();
    }

    public function test_badge_download_handles_unknown_token_and_missing_file(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('badges');
        $event = $this->event();
        $attendee = $this->registeredParticipant($event, '0.00');
        $attendee->forceFill(['badge_path' => 'events/'.$event->id.'/badges/png/attendee-'.$attendee->id.'-missing.png'])->save();
        $this->get(route('public.attendees.badge', ['token' => 'unknown-token']))->assertNotFound();
        $this->get(route('public.attendees.badge', ['token' => $attendee->public_token]))->assertNotFound();
    }
}
