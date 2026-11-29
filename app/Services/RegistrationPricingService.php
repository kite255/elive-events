<?php

namespace App\Services;

use App\Models\Attendee;
use App\Models\AttendeeCategory;
use App\Models\Event;
use App\Models\EventPaymentSetting;
use DomainException;

class RegistrationPricingService
{
    /** @return array{amount: string, currency: string} */
    public function quote(Event $event, ?AttendeeCategory $category = null, bool $public = false): array
    {
        if ($category && ((int) $category->event_id !== (int) $event->getKey()
            || ! $category->is_active || ($public && ! $category->is_public))) {
            throw new DomainException('The participant type is not available for this event.');
        }

        $settings = $event->paymentSetting;
        $currency = $this->currency($settings?->currency ?: 'TZS');

        if (! $settings?->payments_enabled) {
            return ['amount' => '0.00', 'currency' => $currency];
        }

        $mode = $settings->registration_pricing_mode ?? EventPaymentSetting::REGISTRATION_PRICING_FIXED;

        $amount = match ($mode) {
            EventPaymentSetting::REGISTRATION_PRICING_FIXED => $settings->registration_fee,
            EventPaymentSetting::REGISTRATION_PRICING_CATEGORY => $category?->registration_fee_override ?? $settings->registration_fee,
            default => throw new DomainException('Invalid registration pricing mode.'),
        };

        return ['amount' => $this->amount($amount), 'currency' => $currency];
    }

    /** @return array{amount: string, currency: string} */
    public function forAttendee(Attendee $attendee): array
    {
        $event = $attendee->event;
        if (! $event || (int) $event->getKey() !== (int) $attendee->event_id) {
            throw new DomainException('Attendee is not linked to the correct event.');
        }

        if ($attendee->registration_fee_snapshot !== null
            || $attendee->registration_currency_snapshot !== null
            || $attendee->registration_price_locked_at !== null) {
            if ($attendee->registration_fee_snapshot === null
                || $attendee->registration_currency_snapshot === null
                || $attendee->registration_price_locked_at === null) {
                throw new DomainException('Incomplete registration price snapshot.');
            }

            return [
                'amount' => $this->amount($attendee->registration_fee_snapshot),
                'currency' => $this->currency($attendee->registration_currency_snapshot),
            ];
        }

        // Legacy registrations retain event-level pricing until explicitly migrated.
        return [
            'amount' => $event->paymentSetting?->payments_enabled
                ? $this->amount($event->paymentSetting->registration_fee) : '0.00',
            'currency' => $this->currency($event->paymentSetting?->currency ?: 'TZS'),
        ];
    }

    private function amount(mixed $value): string
    {
        $value = (string) $value;
        if (! preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/', $value)) {
            throw new DomainException('Invalid registration fee.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 2, '0');
    }

    private function currency(string $value): string
    {
        $value = strtoupper($value);
        if (! in_array($value, ['TZS', 'USD'], true)) {
            throw new DomainException('Unsupported registration currency.');
        }

        return $value;
    }
}
