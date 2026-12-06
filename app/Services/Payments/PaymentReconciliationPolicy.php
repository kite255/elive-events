<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Carbon\CarbonInterface;

final class PaymentReconciliationPolicy
{
    public function intervalMinutes(
        Payment $payment,
        CarbonInterface $now
    ): int {
        $startedAt = $payment->initiated_at
            ?? $payment->created_at
            ?? $now;

        $age = max(
            0,
            $startedAt->diffInMinutes($now, false)
        );

        return match (true) {
            $age < 10 => 1,
            $age < 30 => 2,
            $age < 120 => 5,
            $age < 1440 => 15,
            $age < 4320 => 60,
            $age < 10080 => 360,
            default => 1440,
        };
    }


    public function failureIntervalMinutes(
        Payment $payment,
        CarbonInterface $now,
        int $failures
    ): int {
        $failureDelay = match (true) {
            $failures <= 1 => 2,
            $failures === 2 => 5,
            $failures === 3 => 15,
            $failures === 4 => 30,
            default => 60,
        };

        return max(
            $failureDelay,
            $this->intervalMinutes($payment, $now)
        );
    }

    public function requiresReview(
        Payment $payment,
        CarbonInterface $now
    ): bool {
        $startedAt = $payment->initiated_at
            ?? $payment->created_at
            ?? $now;

        return $startedAt->diffInMinutes(
            $now,
            false
        ) >= 10080;
    }
}
