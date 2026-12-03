<?php

namespace Tests\Unit;

use App\Models\Attendee;
use App\Models\AttendeeCategory;
use App\Models\Event;
use App\Models\EventPaymentSetting;
use App\Services\RegistrationPricingService;
use DomainException;
use Tests\TestCase;

class RegistrationPricingServiceTest extends TestCase
{
    private function event(string $mode = 'category'): Event
    {
        $event = new Event;
        $event->id = 1;
        $settings = new EventPaymentSetting([
            'payments_enabled' => true,
            'registration_fee' => '50000.00',
            'currency' => 'TZS',
        ]);
        $settings->registration_pricing_mode = $mode;
        $event->setRelation('paymentSetting', $settings);

        return $event;
    }

    private function category(?string $fee): AttendeeCategory
    {
        $category = new AttendeeCategory([
            'event_id' => 1,
            'is_active' => true,
            'is_public' => true,
        ]);
        $category->registration_fee_override = $fee;

        return $category;
    }

    public function test_fixed_price_ignores_category_override(): void
    {
        $this->assertSame(['amount' => '50000.00', 'currency' => 'TZS'],
            (new RegistrationPricingService)->quote($this->event('fixed'), $this->category('20000.00'), true));
    }

    public function test_category_price_inherits_or_overrides_including_zero(): void
    {
        $service = new RegistrationPricingService;
        $event = $this->event();
        $this->assertSame('50000.00', $service->quote($event, $this->category(null))['amount']);
        $this->assertSame('20000.00', $service->quote($event, $this->category('20000.00'))['amount']);
        $this->assertSame('0.00', $service->quote($event, $this->category('0.00'))['amount']);
        $event->paymentSetting->payments_enabled = false;
        $this->assertSame('0.00', $service->quote($event, $this->category('20000.00'))['amount']);
    }

    public function test_cross_event_category_is_rejected(): void
    {
        $category = $this->category('0.00');
        $category->event_id = 2;
        $this->expectException(DomainException::class);
        (new RegistrationPricingService)->quote($this->event(), $category, true);
    }

    public function test_private_category_is_rejected_for_public_quote(): void
    {
        $category = $this->category('0.00');
        $category->is_public = false;
        $this->expectException(DomainException::class);
        (new RegistrationPricingService)->quote($this->event(), $category, true);
    }

    public function test_inactive_category_is_rejected(): void
    {
        $category = $this->category('0.00');
        $category->is_active = false;
        $this->expectException(DomainException::class);
        (new RegistrationPricingService)->quote($this->event(), $category);
    }

    public function test_snapshot_is_preserved_even_after_price_changes(): void
    {
        $event = $this->event();
        $attendee = new Attendee(['event_id' => 1]);
        $attendee->setRelation('event', $event);
        $attendee->registration_fee_snapshot = '20000.00';
        $attendee->registration_currency_snapshot = 'TZS';
        $attendee->registration_price_locked_at = now();
        $event->paymentSetting->registration_fee = '75000.00';
        $event->paymentSetting->currency = 'USD';
        $this->assertSame(['amount' => '20000.00', 'currency' => 'TZS'],
            (new RegistrationPricingService)->forAttendee($attendee));
        $attendee->registration_fee_snapshot = '0.00';
        $this->assertSame('0.00', (new RegistrationPricingService)->forAttendee($attendee)['amount']);
    }

    public function test_legacy_attendee_retains_event_fee(): void
    {
        $attendee = new Attendee(['event_id' => 1]);
        $attendee->setRelation('event', $this->event());
        $this->assertSame('50000.00', (new RegistrationPricingService)->forAttendee($attendee)['amount']);
    }

    public function test_incomplete_snapshot_is_rejected(): void
    {
        $attendee = new Attendee(['event_id' => 1]);
        $attendee->setRelation('event', $this->event());
        $attendee->registration_fee_snapshot = '0.00';
        $this->expectException(DomainException::class);
        (new RegistrationPricingService)->forAttendee($attendee);
    }
}
