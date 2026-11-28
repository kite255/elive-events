<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Services\EventCertificateAccess;
use App\Services\EventCertificateBulkIssuance;
use App\Services\EventCertificatePublishing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EventCertificateRedisWorkerTest extends TestCase
{
    public function test_real_redis_certificate_worker(): void
    {
        if (getenv('CERTIFICATE_WORKER_TEST') !== '1') {
            $this->markTestSkipped('Opt-in real Redis worker test.');
        }
        $this->assertSame('pgsql', DB::getDriverName());
        $connection = DB::connection();
        $this->assertSame('elive_events_concurrency_test', $connection->getDatabaseName());
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $count = filter_var(getenv('CERTIFICATE_BENCHMARK_COUNT') ?: 10, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $this->assertNotFalse($count);
        $queue = 'certificate-test-'.Str::uuid();
        $root = sys_get_temp_dir().'/'.$queue;
        File::makeDirectory($root, 0700, true);
        config([
            'filesystems.disks.local.root' => $root,
            'app.url' => 'https://example.test',
            'queue.default' => 'redis',
            'queue.certificate_queue' => $queue,
            'queue.connections.redis.retry_after' => 180,
            'cache.default' => 'array',
            'mail.default' => 'array',
        ]);
        Storage::forgetDisk('local');
        $worker = null;
        try {
            $user = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]);
            $org = Organization::create(['name' => 'Certificate worker test '.Str::uuid()]);
            $event = Event::create(['organization_id' => $org->id, 'name' => 'Certificate worker test '.Str::uuid(), 'status' => Event::STATUS_ACTIVE]);
            app(EventCertificateAccess::class)->configure($user, $event->id, true, 'checked_in');
            $template = $event->certificateTemplates()->create([
                'name' => 'Participation', 'width' => 1123, 'height' => 794,
                'definition' => ['version' => 1, 'background_color' => '#FFFFFF', 'elements' => array_map(
                    fn ($type, $i) => ['type' => $type, 'x' => 20, 'y' => 20 + 120 * $i, 'width' => 100, 'height' => 100,
                        'font_size' => 20, 'color' => '#161943', 'font_family' => 'brand', 'font_weight' => 400,
                        'font_style' => 'normal', 'text_align' => 'center', 'line_height' => 1.2],
                    ['attendee_name', 'certificate_number', 'qr'], [0, 1, 2]
                )],
            ]);
            app(EventCertificatePublishing::class)->publish($user, $event->id, $template->id);
            $ids = [];
            for ($i = 1; $i <= $count; $i++) {
                $ids[] = Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee '.$i, 'status' => 'checked_in'])->id;
            }
            $this->assertSame(0, Queue::connection('redis')->size($queue));
            $start = microtime(true);
            $this->assertSame($count, app(EventCertificateBulkIssuance::class)->queue($user, $event->id, $template->id, $ids));
            $this->assertSame($count, Queue::connection('redis')->size($queue));
            $queuedAt = microtime(true);
            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (\Illuminate\Support\Facades\DB::getDriverName() !== 'pgsql'
    || \Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'elive_events_concurrency_test'
    || ! $app->environment('testing') || $app->configurationIsCached()
    || ! preg_match('/^certificate-test-[a-f0-9-]{36}$/D', $argv[1])) {
    exit(2);
}
config([
    'filesystems.disks.local.root' => $argv[2],
    'app.url' => 'https://example.test',
    'queue.default' => 'redis',
    'queue.certificate_queue' => $argv[1],
    'queue.connections.redis.retry_after' => 180,
    'queue.failed.driver' => 'null',
    'cache.default' => 'array',
    'mail.default' => 'array',
]);
\Illuminate\Support\Facades\Storage::forgetDisk('local');
exit(\Illuminate\Support\Facades\Artisan::call('queue:work', [
    'connection' => 'redis', '--queue' => $argv[1], '--stop-when-empty' => true,
    '--sleep' => 1, '--timeout' => 60, '--tries' => 5, '--memory' => 256,
]));
PHP;
            $cfg = $connection->getConfig();
            $env = array_merge(getenv(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
                'DB_HOST' => (string) $cfg['host'], 'DB_PORT' => (string) $cfg['port'],
                'DB_DATABASE' => 'elive_events_concurrency_test',
                'DB_USERNAME' => (string) $cfg['username'], 'DB_PASSWORD' => (string) $cfg['password'],
                'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array',
            ]);
            $worker = new Process([PHP_BINARY, '-r', $script, $queue, $root], base_path(), $env, null, 600);
            $this->assertSame(0, $worker->run(), $worker->getErrorOutput());
            $finished = microtime(true);
            $this->assertSame(0, Queue::connection('redis')->size($queue));
            $batchId = DB::table('event_certificate_batches')->where('event_id', $event->id)->value('id');
            $this->assertNotNull($batchId);
            $this->assertSame($count, DB::table('event_certificate_batch_items')->where('event_certificate_batch_id', $batchId)->where('status', 'issued')->count());
            $certificates = $event->certificates()->where('status', 'issued')->get();
            $this->assertCount($count, $certificates);
            $this->assertCount($count, Storage::disk('local')->allFiles('certificates'));
            foreach ($certificates as $certificate) {
                $pdf = Storage::disk('local')->get($certificate->pdf_path);
                $this->assertIsString($pdf);
                $this->assertStringStartsWith('%PDF-', $pdf);
                $audit = $certificate->audits()->where('action', 'issued')->sole();
                $this->assertSame($audit->metadata['pdf_sha256'], hash('sha256', $pdf));
            }
            fwrite(STDOUT, sprintf("\nCertificate benchmark: %d issued, enqueue %.3fs, worker %.3fs, total %.3fs, %.2f certificates/s (worker elapsed).\n",
                $count, $queuedAt - $start, $finished - $queuedAt, $finished - $start, $count / max(0.001, $finished - $queuedAt)));
        } finally {
            if ($worker?->isRunning()) {
                $worker->stop(1);
            }
            try {
                // Only clear this run's randomly named queue; never a normal worker queue.
                Queue::connection('redis')->clear($queue);
            } finally {
                File::deleteDirectory($root);
            }
        }
    }
}
