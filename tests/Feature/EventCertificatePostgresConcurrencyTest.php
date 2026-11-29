<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Services\EventCertificateAccess;
use App\Services\EventCertificateIssuance;
use App\Services\EventCertificatePublishing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EventCertificatePostgresConcurrencyTest extends TestCase
{
    public function test_postgres_certificate_races(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires PostgreSQL and proc_open.');
        }
        $connection = DB::connection();
        $this->assertSame('elive_events_concurrency_test', $connection->getDatabaseName());
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());

        $root = sys_get_temp_dir().'/elive-cert-race-'.Str::uuid();
        File::makeDirectory($root, 0700, true);
        config(['filesystems.disks.local.root' => $root, 'app.url' => 'https://example.test']);
        Storage::forgetDisk('local');
        $processes = [];
        try {
            $user = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]);
            $org = Organization::create(['name' => 'Certificate race '.Str::uuid()]);
            $event = Event::create(['organization_id' => $org->id, 'name' => 'Certificate race '.Str::uuid(), 'status' => Event::STATUS_ACTIVE]);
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
            $first = Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee A', 'status' => 'checked_in']);
            $second = Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee B', 'status' => 'checked_in']);
            $third = Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic attendee C', 'status' => 'checked_in']);

            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (\Illuminate\Support\Facades\DB::getDriverName() !== 'pgsql'
    || \Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'elive_events_concurrency_test'
    || ! $app->environment('testing') || $app->configurationIsCached()) {
    exit(2);
}
config(['filesystems.disks.local.root' => $argv[6], 'app.url' => 'https://example.test', 'queue.default' => 'database', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.certificate_distribution_enabled' => true]);
\Illuminate\Support\Facades\Storage::forgetDisk('local');
\Illuminate\Support\Facades\Bus::fake();
\Illuminate\Support\Facades\DB::statement("SET lock_timeout = '15s'");
$user = \App\Models\User::findOrFail((int) $argv[2]);
$eventId = (int) $argv[3];
$templateId = (int) $argv[4];
$id = (int) $argv[5];
file_put_contents($argv[7], 'ready');
$deadline = microtime(true) + 20;
while (! is_file($argv[8])) {
    if (microtime(true) > $deadline) { exit(3); }
    usleep(10000);
}
try {
    match ($argv[1]) {
        'prepare' => app(\App\Services\EventCertificateIssuance::class)->prepare($user, $eventId, $id, $templateId),
        'bulk' => app(\App\Services\EventCertificateBulkIssuance::class)->queue($user, $eventId, $templateId, [$id]),
        'finalize' => app(\App\Services\EventCertificateFinalization::class)->finalize($user, $eventId, $id),
        'reserve_delivery' => (function () use ($user, $eventId, $id) {
            $settings = \App\Models\EventCertificateSetting::query()->where('event_id', $eventId)->firstOrFail();
            return app(\App\Services\EventCertificateDelivery::class)->reserve(
                $user, $eventId, $id, 'email', $settings->distribution_enabled_at->toDateTimeString(), $settings->distribution_version
            );
        })(),
    };
    echo 'accepted';
} catch (\Illuminate\Validation\ValidationException $e) {
    echo 'rejected';
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    if ($e->getStatusCode() !== 422) { throw $e; }
    echo 'rejected';
}
PHP;
            $cfg = $connection->getConfig();
            $env = array_merge(getenv(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
                'DB_HOST' => (string) $cfg['host'], 'DB_PORT' => (string) $cfg['port'],
                'DB_DATABASE' => 'elive_events_concurrency_test',
                'DB_USERNAME' => (string) $cfg['username'], 'DB_PASSWORD' => (string) $cfg['password'],
                'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array',
            ]);
            $race = function (string $mode, int $a, int $b, array $expected) use ($script, $env, $root, $user, $event, $template, &$processes): void {
                $prefix = $root.'/'.Str::uuid();
                $pair = [];
                foreach ([$a, $b] as $i => $id) {
                    $process = new Process([PHP_BINARY, '-r', $script, $mode, (string) $user->id, (string) $event->id,
                        (string) $template->id, (string) $id, $root, $prefix.'-'.$i, $prefix.'-go'], base_path(), $env, null, 60);
                    $processes[] = $process;
                    $pair[] = $process;
                    $process->start();
                }
                $deadline = microtime(true) + 15;
                while (! is_file($prefix.'-0') || ! is_file($prefix.'-1')) {
                    if (microtime(true) > $deadline || ! $pair[0]->isRunning() || ! $pair[1]->isRunning()) {
                        $this->fail('Race participants did not reach barrier: '.$pair[0]->getErrorOutput().' '.$pair[1]->getErrorOutput());
                    }
                    usleep(10000);
                }
                touch($prefix.'-go');
                $results = [];
                foreach ($pair as $process) {
                    $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                    $results[] = trim($process->getOutput());
                }
                sort($results);
                sort($expected);
                $this->assertSame($expected, $results);
            };
            $race('prepare', $first->id, $first->id, ['accepted', 'rejected']);
            $this->assertSame(1, $event->certificates()->where('attendee_id', $first->id)->count());
            $certificate = $event->certificates()->where('attendee_id', $first->id)->firstOrFail();
            $race('finalize', $certificate->id, $certificate->id, ['accepted', 'rejected']);
            $issued = $certificate->fresh();
            $this->assertSame('issued', $issued->status);
            $this->assertSame(1, $issued->audits()->where('action', 'issued')->count());
            $this->assertSame([$issued->pdf_path], Storage::disk('local')->allFiles('certificates'));
            $race('bulk', $second->id, $second->id, ['accepted', 'rejected']);
            $this->assertSame(1, DB::table('event_certificate_batches')->where('event_id', $event->id)->count());
            $other = app(EventCertificateIssuance::class)->prepare($user, $event->id, $third->id, $template->id);
            $secondCertificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $second->id, $template->id);
            $race('finalize', $other->id, $secondCertificate->id, ['accepted', 'accepted']);
            $this->assertSame(3, $event->certificates()->where('status', 'issued')->count());
            $this->assertCount(3, Storage::disk('local')->allFiles('certificates'));

            // Independent PostgreSQL sessions race for the same automatic delivery reservation.
            $first->update(['email' => 'concurrency@example.test']);
            $settings = app(\App\Services\EventCertificateDistributionSettings::class)->configure(
                $user, $event->id, true, 'checked_in', 'automatic', true, false, null
            );
            // Explicitly establish a valid activation preceding the synthetic issued fixture.
            $settings->forceFill(['distribution_enabled_at' => $issued->issued_at->copy()->subSecond()])->save();
            $race('reserve_delivery', $issued->id, $issued->id, ['accepted', 'rejected']);
            $this->assertSame(1, DB::table('event_certificate_deliveries')->where('event_certificate_id', $issued->id)->where('channel', 'email')->count());
            $this->assertSame(1, $issued->audits()->where('action', 'distribution_reserved')->count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            File::deleteDirectory($root);
        }
    }
}
