<?php

namespace Tests\Feature\Badges;

use App\Models\BadgeType;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BadgeTypePostgresConcurrencyTest extends TestCase
{
    public function test_concurrent_default_switches_leave_one_default(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires PostgreSQL and proc_open.');
        }

        $this->assertSame('elive_events_concurrency_test', DB::connection()->getDatabaseName());
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());

        $root = sys_get_temp_dir().'/badge-default-race-'.Str::uuid();
        File::makeDirectory($root, 0700, true);
        $processes = [];
        $organization = null;

        try {
            $organization = Organization::create(['name' => 'Badge race '.Str::uuid()]);
            $event = Event::create(['organization_id' => $organization->id, 'name' => 'Badge race '.Str::uuid(), 'status' => Event::STATUS_ACTIVE]);
            $outside = Event::create(['organization_id' => $organization->id, 'name' => 'Other event '.Str::uuid(), 'status' => Event::STATUS_ACTIVE]);
            $original = BadgeType::create(['event_id' => $event->id, 'name' => 'Delegate', 'is_default' => true]);
            $a = BadgeType::create(['event_id' => $event->id, 'name' => 'VIP']);
            $b = BadgeType::create(['event_id' => $event->id, 'name' => 'Staff']);
            $other = BadgeType::create(['event_id' => $outside->id, 'name' => 'Delegate', 'is_default' => true]);

            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (\Illuminate\Support\Facades\DB::getDriverName() !== 'pgsql'
    || \Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'elive_events_concurrency_test'
    || ! $app->environment('testing') || $app->configurationIsCached()) {
    exit(2);
}
\Illuminate\Support\Facades\DB::statement("SET lock_timeout = '15s'");
$type = \App\Models\BadgeType::findOrFail((int) $argv[1]);
file_put_contents($argv[2], 'ready');
$deadline = microtime(true) + 20;
while (! is_file($argv[3])) {
    if (microtime(true) > $deadline) { exit(3); }
    usleep(10000);
}
if (! $type->update(['is_default' => true])) { exit(4); }
echo 'accepted';
PHP;
            $cfg = DB::connection()->getConfig();
            $env = array_merge(getenv(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
                'DB_HOST' => (string) $cfg['host'], 'DB_PORT' => (string) $cfg['port'],
                'DB_DATABASE' => 'elive_events_concurrency_test',
                'DB_USERNAME' => (string) $cfg['username'], 'DB_PASSWORD' => (string) $cfg['password'],
                'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
            ]);

            foreach ([$a, $b] as $i => $type) {
                $process = new Process([PHP_BINARY, '-r', $script, (string) $type->id, $root.'/ready-'.$i, $root.'/go'], base_path(), $env, null, 60);
                $processes[] = $process;
                $process->start();
            }

            $deadline = microtime(true) + 15;
            while (! is_file($root.'/ready-0') || ! is_file($root.'/ready-1')) {
                if (microtime(true) > $deadline || ! $processes[0]->isRunning() || ! $processes[1]->isRunning()) {
                    $this->fail('Concurrent badge requests did not reach the barrier.');
                }
                usleep(10000);
            }
            touch($root.'/go');

            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $this->assertSame('accepted', trim($process->getOutput()));
            }

            $this->assertFalse($original->fresh()->is_default);
            $this->assertTrue($other->fresh()->is_default);
            $defaults = BadgeType::where('event_id', $event->id)->where('is_default', true)->pluck('id');
            $this->assertCount(1, $defaults);
            $this->assertContains($defaults->first(), [$a->id, $b->id]);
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
