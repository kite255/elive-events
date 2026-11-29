<?php

namespace App\Services\Payments;

use App\Models\EventPaymentSetting;
use InvalidArgumentException;

final class RegistrationFinancialSnapshot
{
    private static function minor(string $value, int $maxWholeDigits): int
    {
        if (! preg_match('/^(0|[1-9][0-9]*)(\.[0-9]{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Invalid financial decimal.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        if (strlen($whole) > $maxWholeDigits) {
            throw new InvalidArgumentException('Financial amount out of range.');
        }

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function fee(int $gross, int $basisPoints): int
    {
        // Divide first to avoid overflow on large amounts.
        return intdiv($gross, 10000) * $basisPoints
            + intdiv(($gross % 10000) * $basisPoints + 5000, 10000);
    }

    public static function calculate(string $amount, string $currency, EventPaymentSetting $setting): array
    {
        $gross = self::minor($amount, 12);
        $commissionRate = self::minor((string) $setting->platform_commission_rate, 3);
        $gatewayRate = self::minor((string) $setting->gateway_fee_rate, 3);
        $bearer = $setting->gateway_fee_bearer;

        if (! in_array($currency, ['TZS', 'USD'], true)
            || $commissionRate > 10000 || $gatewayRate > 10000
            || ! in_array($bearer, ['organizer', 'elive', 'customer'], true)
            || ($bearer === 'organizer' && $commissionRate + $gatewayRate > 10000)) {
            throw new InvalidArgumentException('Invalid registration fee configuration.');
        }

        $commission = self::fee($gross, $commissionRate);
        $gateway = self::fee($gross, $gatewayRate);
        $deductions = $commission + ($bearer === 'organizer' ? $gateway : 0);

        return [
            'version' => 1,
            'currency' => $currency,
            'gross_minor' => $gross,
            'commission_basis_points' => $commissionRate,
            'commission_minor' => $commission,
            'gateway_basis_points' => $gatewayRate,
            'estimated_gateway_minor' => $gateway,
            'gateway_fee_bearer' => $bearer,
            'estimated_deductions_minor' => $deductions,
            'estimated_organizer_net_minor' => max(0, $gross - $deductions),
            'customer_surcharge_minor' => 0,
            'captured_at' => now()->toIso8601String(),
        ];
    }
}
