<?php

namespace Tests\Feature\Payments;

use App\Models\Event;
use App\Models\Organization;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\Payments\ScheduledPaymentReconciliation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaymentReconciliationRedisConcurrencyTest extends TestCase
{
    public function test_concurrent_scheduled_reconciliation_respects_redis_lock(): void
    {
        if (getenv('PAYMENT_RECONCILIATION_CONCURRENCY_TEST') !== '1') {
            $this->markTestSkipped('Opt-in PostgreSQL and Redis concurrency test.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('pgsql', DB::getDriverName());

        $connection = DB::connection();

        $this->assertSame(
            'elive_events_concurrency_test',
            $connection->getDatabaseName()
        );

        $this->assertSame(
            'elive-revamp-test-postgres',
            config('database.connections.pgsql.host')
        );

        $this->assertSame(
            'elive-revamp-test-redis',
            config('database.redis.cache.host')
        );

        $this->assertEmpty(
            config('database.redis.cache.url')
        );

        config(['cache.default' => 'redis']);

        Http::preventStrayRequests();

        $root = sys_get_temp_dir()
            .'/payment-reconciliation-'.Str::uuid();

        File::makeDirectory($root, 0700, true);

        $process = null;
        $organization = null;
        $event = null;
        $payment = null;

        try {
            $organization = Organization::create([
                'name' => 'Synthetic reconciliation '.Str::uuid(),
            ]);

            $event = Event::create([
                'organization_id' => $organization->id,
                'name' => 'Synthetic reconciliation event',
                'slug' => 'reconciliation-'.Str::uuid(),
                'status' => Event::STATUS_ACTIVE,
            ]);

            $payment = Payment::create([
                'organization_id' => $organization->id,
                'event_id' => $event->id,
                'reference' => 'RECON-'.Str::uuid(),
                'provider_tracking_id' => 'TRACK-'.Str::uuid(),
                'amount' => 1000,
                'currency' => 'TZS',
                'status' => Payment::STATUS_PROCESSING,
                'initiated_at' => now()->subMinutes(2),
            ]);

            $payment->forceFill([
                'next_reconcile_at' => '2000-01-01 00:00:00',
            ])->save();

            $script = <<<'CHILD'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';

$app->make(
    \Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

if (
    ! $app->environment('testing')
    || $app->configurationIsCached()
    || \Illuminate\Support\Facades\DB::connection()
        ->getDatabaseName() !== 'elive_events_concurrency_test'
    || config('database.connections.pgsql.host')
        !== 'elive-revamp-test-postgres'
    || config('database.redis.cache.host')
        !== 'elive-revamp-test-redis'
    || filled(config('database.redis.cache.url'))
) {
    exit(2);
}

config(['cache.default' => 'redis']);

\Illuminate\Support\Facades\Http::preventStrayRequests();

$id = (int) $argv[1];
$root = $argv[2];

$mock = \Mockery::mock(
    \App\Services\Payments\PaymentService::class
);

$mock->shouldReceive('syncFromGateway')
    ->once()
    ->andReturnUsing(function ($payment) use ($id, $root) {
        if ($payment->id !== $id) {
            throw new \RuntimeException('Unexpected payment.');
        }

        file_put_contents($root.'/entered', '1');

        $deadline = microtime(true) + 20;

        while (! is_file($root.'/release')) {
            if (microtime(true) >= $deadline) {
                throw new \RuntimeException('Release timeout.');
            }

            usleep(50000);
            clearstatcache();
        }

        return $payment;
    });

$app->instance(
    \App\Services\Payments\PaymentService::class,
    $mock
);

$summary = $app->make(
    \App\Services\Payments\ScheduledPaymentReconciliation::class
)->run(1);

\Mockery::close();

echo json_encode($summary);
CHILD;

            $cfg = $connection->getConfig();

            $env = array_merge(getenv(), [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'pgsql',
                'DB_URL' => '',
                'DB_HOST' => (string) $cfg['host'],
                'DB_PORT' => (string) $cfg['port'],
                'DB_DATABASE' => 'elive_events_concurrency_test',
                'DB_USERNAME' => (string) $cfg['username'],
                'DB_PASSWORD' => (string) $cfg['password'],
                'CACHE_STORE' => 'redis',
                'QUEUE_CONNECTION' => 'sync',
                'MAIL_MAILER' => 'array',
            ]);

            $process = new Process(
                [
                    PHP_BINARY,
                    '-r',
                    $script,
                    (string) $payment->id,
                    $root,
                ],
                base_path(),
                $env,
                null,
                35
            );

            $process->start();

            $deadline = microtime(true) + 10;

            while (! is_file($root.'/entered')) {
                $this->assertTrue(
                    $process->isRunning(),
                    $process->getErrorOutput()
                );

                if (microtime(true) >= $deadline) {
                    $this->fail('First process did not enter gateway mock.');
                }

                usleep(50000);
                clearstatcache();
            }

            $this->assertSame(
                1,
                $payment->fresh()->reconciliation_attempts
            );

            // Reload the claim written by the child process.
            $payment->refresh();

            $this->assertTrue(
                $payment->next_reconcile_at->isFuture()
            );

            // Simulate the due time becoming eligible while
            // the original gateway request is still running.
            $payment->forceFill([
                'next_reconcile_at' => '2000-01-01 00:00:00',
            ])->save();

            $payment->refresh();

            $this->assertTrue(
                $payment->next_reconcile_at->isPast()
            );

            $this->mock(PaymentService::class)
                ->shouldNotReceive('syncFromGateway');

            $summary = app(
                ScheduledPaymentReconciliation::class
            )->run(1);

            $this->assertSame(0, $summary['processed']);
            $this->assertSame(0, $summary['failed']);
            $this->assertSame(1, $summary['skipped']);

            $this->assertSame(
                1,
                $payment->fresh()->reconciliation_attempts
            );

            file_put_contents($root.'/release', '1');

            $this->assertSame(
                0,
                $process->wait(),
                $process->getErrorOutput()
            );

            $result = json_decode(
                trim($process->getOutput()),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->assertSame(1, $result['processed']);
            $this->assertSame(0, $result['failed']);

            $this->assertSame(
                1,
                $payment->fresh()->reconciliation_attempts
            );

            $this->assertSame(
                Payment::STATUS_PROCESSING,
                $payment->fresh()->status
            );
        } finally {
            if ($process?->isRunning()) {
                file_put_contents($root.'/release', '1');
                $process->stop(2);
            }

            $payment?->delete();
            $event?->delete();
            $organization?->delete();

            File::deleteDirectory($root);
        }
    }
}
