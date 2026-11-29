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
}
