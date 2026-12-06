<?php

namespace Tests\Feature\Payments;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ReconcilePendingPaymentsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_command_exists(): void
    {
        $this->artisan('payments:reconcile')
            ->assertExitCode(0);
    }

    public function test_pending_payment_is_synchronized_with_gateway(): void
    {
        $payment = $this->createPayment(
            Payment::STATUS_PENDING,
            'tracking-pending-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use ($payment): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->withArgs(
                        fn (Payment $receivedPayment) =>
                            $receivedPayment->is($payment)
                    )
                    ->andReturn($payment);
            }
        );

        $this->artisan('payments:reconcile')
            ->assertExitCode(0);
    }

    public function test_processing_payment_is_synchronized_with_gateway(): void
    {
        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'tracking-processing-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use ($payment): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->withArgs(
                        fn (Payment $receivedPayment) =>
                            $receivedPayment->is($payment)
                    )
                    ->andReturn($payment);
            }
        );

        $this->artisan('payments:reconcile')
            ->assertExitCode(0);
    }

    public function test_pending_payment_without_tracking_id_is_skipped(): void
    {
        $this->createPayment(
            Payment::STATUS_PENDING,
            null
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock): void {
                $mock->shouldNotReceive(
                    'syncFromGateway'
                );
            }
        );

        $this->artisan('payments:reconcile')
            ->assertExitCode(0);
    }

    public function test_completed_payment_is_skipped(): void
    {
        $this->createPayment(
            Payment::STATUS_COMPLETED,
            'tracking-completed-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock): void {
                $mock->shouldNotReceive(
                    'syncFromGateway'
                );
            }
        );

        $this->artisan('payments:reconcile')
            ->assertExitCode(0);
    }

    public function test_one_failed_reconciliation_does_not_stop_other_payments(): void
    {
        $firstPayment = $this->createPayment(
            Payment::STATUS_PENDING,
            'tracking-failed-001'
        );

        $secondPayment = $this->createPayment(
            Payment::STATUS_PENDING,
            'tracking-success-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use (
                $firstPayment,
                $secondPayment
            ): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->withArgs(
                        fn (Payment $payment) =>
                            $payment->is($firstPayment)
                    )
                    ->andThrow(
                        new RuntimeException(
                            'Gateway temporarily unavailable.'
                        )
                    );

                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->withArgs(
                        fn (Payment $payment) =>
                            $payment->is($secondPayment)
                    )
                    ->andReturn($secondPayment);
            }
        );

        $this->artisan('payments:reconcile')
            ->assertExitCode(0);
    }


    public function test_payment_is_not_polled_again_before_due_time(): void
    {
        $this->freezeTime();

        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-repeat-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use ($payment): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->andReturn($payment);
            }
        );

        $this->artisan('payments:reconcile')->assertExitCode(0);
        $this->artisan('payments:reconcile')->assertExitCode(0);

        $payment->refresh();

        $this->assertSame(1, $payment->reconciliation_attempts);
        $this->assertNotNull($payment->last_reconciled_at);
        $this->assertTrue($payment->next_reconcile_at->isFuture());
    }

    public function test_payment_is_polled_again_when_due(): void
    {
        $this->freezeTime();

        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-due-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use ($payment): void {
                $mock->shouldReceive('syncFromGateway')
                    ->twice()
                    ->andReturn($payment);
            }
        );

        $this->artisan('payments:reconcile')->assertExitCode(0);

        $this->travel(3)->minutes();

        $this->artisan('payments:reconcile')->assertExitCode(0);

        $this->assertSame(
            2,
            $payment->fresh()->reconciliation_attempts
        );
    }

    public function test_old_payment_is_flagged_without_changing_status(): void
    {
        $this->freezeTime();

        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-old-001'
        );

        $payment->forceFill([
            'initiated_at' => now()->subDays(90),
        ])->save();

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use ($payment): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->andReturn($payment);
            }
        );

        $this->artisan('payments:reconcile')->assertExitCode(0);
        $this->artisan('payments:reconcile')->assertExitCode(0);

        $payment->refresh();

        $this->assertSame(
            Payment::STATUS_PROCESSING,
            $payment->status
        );

        $this->assertSame(1, $payment->reconciliation_attempts);
        $this->assertNotNull(
            $payment->reconciliation_review_required_at
        );

        $this->assertSame(
            now()->addDay()->getTimestamp(),
            $payment->next_reconcile_at->getTimestamp()
        );
    }

    public function test_reconciliation_batch_is_bounded(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->createPayment(
                Payment::STATUS_PENDING,
                'adaptive-batch-'.$i
            );
        }

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock): void {
                $mock->shouldReceive('syncFromGateway')
                    ->twice()
                    ->andReturnUsing(
                        fn (Payment $payment) => $payment
                    );
            }
        );

        $summary = app(
            \App\Services\Payments\ScheduledPaymentReconciliation::class
        )->run(2);

        $this->assertSame(2, $summary['processed']);

        $this->assertSame(
            2,
            Payment::query()
                ->whereNotNull('last_reconciled_at')
                ->count()
        );

        $this->assertSame(
            1,
            Payment::query()
                ->whereNull('last_reconciled_at')
                ->count()
        );
    }

    public function test_failed_gateway_attempt_is_not_immediately_repeated(): void
    {
        $this->freezeTime();

        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-error-001'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->andThrow(
                        new RuntimeException('Synthetic gateway failure.')
                    );
            }
        );

        $this->artisan('payments:reconcile')->assertExitCode(0);
        $this->artisan('payments:reconcile')->assertExitCode(0);

        $payment->refresh();

        $this->assertSame(1, $payment->reconciliation_attempts);

        $this->assertSame(
            Payment::STATUS_PROCESSING,
            $payment->status
        );

        $this->assertTrue($payment->next_reconcile_at->isFuture());
    }


    public function test_locked_payment_is_skipped(): void
    {
        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-lock-001'
        );

        $this->mock(PaymentService::class)
            ->shouldNotReceive('syncFromGateway');

        $lock = \Illuminate\Support\Facades\Cache::lock(
            'payments:scheduled-reconciliation:'.$payment->id,
            600
        );

        $this->assertTrue($lock->get());

        try {
            $summary = app(
                \App\Services\Payments\ScheduledPaymentReconciliation::class
            )->run();

            $this->assertSame(0, $summary['processed']);
            $this->assertSame(1, $summary['skipped']);
            $this->assertSame(
                0,
                $payment->fresh()->reconciliation_attempts
            );
        } finally {
            $lock->release();
        }
    }

    public function test_overdue_payment_precedes_new_payment(): void
    {
        $this->freezeTime();

        $overdue = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-fairness-old'
        );

        $overdue->forceFill([
            'next_reconcile_at' => now()->subMinutes(5),
        ])->save();

        $new = $this->createPayment(
            Payment::STATUS_PENDING,
            'adaptive-fairness-new'
        );

        $this->mock(
            PaymentService::class,
            function (MockInterface $mock) use ($overdue): void {
                $mock->shouldReceive('syncFromGateway')
                    ->once()
                    ->withArgs(
                        fn (Payment $payment) =>
                            $payment->is($overdue)
                    )
                    ->andReturn($overdue);
            }
        );

        $summary = app(
            \App\Services\Payments\ScheduledPaymentReconciliation::class
        )->run(1);

        $this->assertSame(1, $summary['processed']);

        $this->assertSame(
            1,
            $overdue->fresh()->reconciliation_attempts
        );

        $this->assertSame(
            0,
            $new->fresh()->reconciliation_attempts
        );
    }


    public function test_gateway_failures_increase_reconciliation_backoff(): void
    {
        $this->freezeTime();

        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-backoff-001'
        );

        $this->mock(PaymentService::class)
            ->shouldReceive('syncFromGateway')
            ->twice()
            ->andThrow(
                new RuntimeException('Synthetic gateway failure.')
            );

        $this->artisan('payments:reconcile')->assertExitCode(0);

        $payment->refresh();

        $this->assertSame(
            1,
            $payment->reconciliation_consecutive_failures
        );

        $this->assertNotNull(
            $payment->last_reconciliation_failed_at
        );

        $this->travel(3)->minutes();

        $this->artisan('payments:reconcile')->assertExitCode(0);

        $payment->refresh();

        $this->assertSame(
            2,
            $payment->reconciliation_consecutive_failures
        );

        $this->assertSame(
            now()->addMinutes(5)->getTimestamp(),
            $payment->next_reconcile_at->getTimestamp()
        );

        $this->assertSame(
            Payment::STATUS_PROCESSING,
            $payment->status
        );
    }

    public function test_successful_reconciliation_resets_failure_counter(): void
    {
        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-backoff-success'
        );

        $payment->forceFill([
            'reconciliation_consecutive_failures' => 3,
            'last_reconciliation_failed_at' => now()->subHour(),
        ])->save();

        $this->mock(PaymentService::class)
            ->shouldReceive('syncFromGateway')
            ->once()
            ->andReturn($payment);

        $this->artisan('payments:reconcile')->assertExitCode(0);

        $this->assertSame(
            0,
            $payment->fresh()->reconciliation_consecutive_failures
        );

        $this->assertNotNull(
            $payment->fresh()->last_reconciliation_failed_at
        );
    }

    public function test_failure_does_not_shorten_old_payment_interval(): void
    {
        $this->freezeTime();

        $payment = $this->createPayment(
            Payment::STATUS_PROCESSING,
            'adaptive-backoff-old'
        );

        $payment->forceFill([
            'initiated_at' => now()->subDays(90),
        ])->save();

        $this->mock(PaymentService::class)
            ->shouldReceive('syncFromGateway')
            ->once()
            ->andThrow(
                new RuntimeException('Synthetic gateway failure.')
            );

        $this->artisan('payments:reconcile')->assertExitCode(0);

        $payment->refresh();

        $this->assertSame(
            now()->addDay()->getTimestamp(),
            $payment->next_reconcile_at->getTimestamp()
        );

        $this->assertSame(
            1,
            $payment->reconciliation_consecutive_failures
        );
    }

    private function createPayment(
        string $status,
        ?string $trackingId
    ): Payment {
        $organization = Organization::query()->create([
            'name' =>
                'Reconciliation Test Organization '.uniqid(),
            'email' =>
                uniqid().'@reconciliation.example.com',
        ]);

        $event = Event::query()->create([
            'organization_id' =>
                $organization->id,

            'name' =>
                'Reconciliation Test Event '.uniqid(),

            'venue' =>
                'Test Venue',

            'starts_at' =>
                now()->addDay(),

            'ends_at' =>
                now()->addDays(2),

            'status' =>
                Event::STATUS_ACTIVE,

            'registration_is_open' =>
                true,
        ]);

        $attendee = Attendee::query()->create([
            'event_id' =>
                $event->id,

            'full_name' =>
                'Reconciliation Test Attendee',

            'email' =>
                uniqid().'@attendee.example.com',

            'status' =>
                'registered',

            'registration_source' =>
                'manual',
        ]);

        return Payment::query()->create([
            'organization_id' =>
                $organization->id,

            'event_id' =>
                $event->id,

            'attendee_id' =>
                $attendee->id,

            'reference' =>
                'RECON-'.strtoupper(uniqid()),

            'amount' =>
                1000,

            'currency' =>
                'TZS',

            'status' =>
                $status,

            'provider_tracking_id' =>
                $trackingId,

            'initiated_at' =>
                now()->subMinutes(10),
        ]);
    }
}