<?php

namespace Tests\Unit;

use App\Models\EventPaymentSetting;
use App\Services\Payments\RegistrationFinancialSnapshot;
use InvalidArgumentException;
use Tests\TestCase;

class RegistrationFinancialSnapshotTest extends TestCase
{
    private function setting(string $bearer = 'organizer', string $commission = '7.00', string $gateway = '3.00'): EventPaymentSetting
    {
        return new EventPaymentSetting([
            'platform_commission_rate' => $commission,
            'gateway_fee_rate' => $gateway,
            'gateway_fee_bearer' => $bearer,
        ]);
    }

    public function test_organizer_bears_gateway_fee(): void
    {
        $snapshot = RegistrationFinancialSnapshot::calculate('50000.00', 'TZS', $this->setting());
        $this->assertSame(5000000, $snapshot['gross_minor']);
        $this->assertSame(350000, $snapshot['commission_minor']);
        $this->assertSame(150000, $snapshot['estimated_gateway_minor']);
        $this->assertSame(4500000, $snapshot['estimated_organizer_net_minor']);
    }

    public function test_elive_bears_gateway_fee(): void
    {
        $snapshot = RegistrationFinancialSnapshot::calculate('50000.00', 'TZS', $this->setting('elive'));
        $this->assertSame(4650000, $snapshot['estimated_organizer_net_minor']);
    }

    public function test_customer_allocation_does_not_add_checkout_surcharge(): void
    {
        $snapshot = RegistrationFinancialSnapshot::calculate('50000.00', 'TZS', $this->setting('customer'));
        $this->assertSame(0, $snapshot['customer_surcharge_minor']);
        $this->assertSame(5000000, $snapshot['gross_minor']);
    }

    public function test_zero_amount_has_no_percentage_charges(): void
    {
        $snapshot = RegistrationFinancialSnapshot::calculate('0.00', 'TZS', $this->setting());
        $this->assertSame(0, $snapshot['commission_minor']);
        $this->assertSame(0, $snapshot['estimated_gateway_minor']);
    }

    public function test_excessive_combined_deductions_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RegistrationFinancialSnapshot::calculate('50000.00', 'TZS', $this->setting('organizer', '90.00', '20.00'));
    }
}
