<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ScheduledPaymentReconciliation
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentReconciliationPolicy $policy,
    ) {}

    public function run(
        int $limit = 100,
        int $budgetSeconds = 40
    ): array
    {
        $summary = [
            'processed' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        $limit = max(1, min(100, $limit));
        $budgetSeconds = max(1, min(50, $budgetSeconds));
        $startedAt = hrtime(true);
        $now = now();

        $ids = Payment::query()
            ->whereIn('status', [
                Payment::STATUS_PENDING,
                Payment::STATUS_PROCESSING,
            ])
            ->whereNotNull('provider_tracking_id')
            ->where('provider_tracking_id', '<>', '')
            ->where(function ($query) use ($now): void {
                $query->whereNull('next_reconcile_at')
                    ->orWhere('next_reconcile_at', '<=', $now);
            })
            ->orderByRaw(
                'COALESCE(next_reconcile_at, created_at)'
            )
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            if (
                (hrtime(true) - $startedAt) / 1_000_000_000
                >= $budgetSeconds
            ) {
                break;
            }

            try {
                $lock = Cache::lock(
                    'payments:scheduled-reconciliation:'.$id,
                    600
                );

                if (! $lock->get()) {
                    $summary['skipped']++;
                    continue;
                }

                try {
                    $payment = $this->claim((int) $id);

                    if (! $payment) {
                        $summary['skipped']++;
                        continue;
                    }

                    try {
                        $this->payments->syncFromGateway($payment);
                    } catch (Throwable $exception) {
                        $this->recordFailure($payment);
                        throw $exception;
                    }

                    $this->recordSuccess($payment);

                    $summary['processed']++;
                } finally {
                    $lock->release();
                }
            } catch (Throwable $exception) {
                $summary['failed']++;

                Log::warning(
                    'Scheduled payment reconciliation failed.',
                    [
                        'payment_id' => $id,
                        'exception_class' => $exception::class,
                    ]
                );
            }
        }

        return $summary;
    }


    private function recordFailure(Payment $attempt): void
    {
        DB::transaction(function () use ($attempt): void {
            $payment = Payment::query()
                ->lockForUpdate()
                ->find($attempt->id);

            if (
                ! $payment
                || $payment->reconciliation_attempts
                    !== $attempt->reconciliation_attempts
                || ! in_array($payment->status, [
                    Payment::STATUS_PENDING,
                    Payment::STATUS_PROCESSING,
                ], true)
            ) {
                return;
            }

            $now = now();

            $failures = min(
                1000000,
                $payment->reconciliation_consecutive_failures + 1
            );

            $next = $now->copy()->addMinutes(
                $this->policy->failureIntervalMinutes(
                    $payment,
                    $now,
                    $failures
                )
            );

            if (
                $payment->next_reconcile_at !== null
                && $payment->next_reconcile_at->isAfter($next)
            ) {
                $next = $payment->next_reconcile_at;
            }

            $payment->forceFill([
                'reconciliation_consecutive_failures' => $failures,
                'last_reconciliation_failed_at' => $now,
                'next_reconcile_at' => $next,
            ])->save();
        });
    }

    private function recordSuccess(Payment $attempt): void
    {
        Payment::query()
            ->whereKey($attempt->id)
            ->where(
                'reconciliation_attempts',
                $attempt->reconciliation_attempts
            )
            ->where('reconciliation_consecutive_failures', '>', 0)
            ->update([
                'reconciliation_consecutive_failures' => 0,
            ]);
    }

    private function claim(int $id): ?Payment
    {
        return DB::transaction(function () use ($id): ?Payment {
            $now = now();

            $payment = Payment::query()
                ->lockForUpdate()
                ->find($id);

            if (
                ! $payment
                || ! in_array($payment->status, [
                    Payment::STATUS_PENDING,
                    Payment::STATUS_PROCESSING,
                ], true)
                || blank($payment->provider_tracking_id)
            ) {
                return null;
            }

            if (
                $payment->next_reconcile_at !== null
                && $payment->next_reconcile_at->isAfter($now)
            ) {
                return null;
            }

            $attributes = [
                'last_reconciled_at' => $now,
                'next_reconcile_at' => $now->copy()->addMinutes(
                    $this->policy->intervalMinutes($payment, $now)
                ),
                'reconciliation_attempts' =>
                    $payment->reconciliation_attempts + 1,
            ];

            if (
                $this->policy->requiresReview($payment, $now)
                && $payment->reconciliation_review_required_at === null
            ) {
                $attributes['reconciliation_review_required_at'] = $now;
            }

            $payment->forceFill($attributes)->save();

            return $payment;
        });
    }
}
