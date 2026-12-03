<?php

// Test-only subprocess. Never point this at a non-disposable database.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$expectedDatabase = 'elive_merchandise_test';
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'pgsql'
    || ! \Tests\Support\MerchandiseTestDatabase::allows(\Tests\Support\MerchandiseTestDatabase::fromEnvironment())) {
    fwrite(STDERR, "Unsafe database configuration.\n");
    exit(2);
}

$path = $argv[1] ?? '';
$marker = $argv[2] ?? '';
if (! str_starts_with($path, '/events/') || ! str_contains($path, '/merchandise/') || ! $marker) {
    exit(2);
}

// Signal process startup before bootstrapping Laravel, which may query the DB.
file_put_contents($marker, 'started');

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$request = Request::create($path, 'POST', [
    'buyer_name' => 'Concurrent Buyer',
    'buyer_phone' => '255700000000',
    'quantity' => 1,
    'fulfillment_method' => 'event_pickup',
], [], [], ['HTTP_ACCEPT' => 'application/json']);

// Routing may resolve during bootstrap, so bind the request first.
$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (config('database.default') !== 'pgsql' || ! $app->environment('testing')
    || $app->configurationIsCached()
    || ! \Tests\Support\MerchandiseTestDatabase::allows(config('database.connections.pgsql'))
    || \Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'elive_merchandise_test') {
    fwrite(STDERR, "Actual database configuration mismatch.\n");
    exit(2);
}

$variantId = isset($argv[3]) ? (int) $argv[3] : null;
if ($variantId !== null && $variantId > 0) {
    $request->merge(['merchandise_variant_id' => $variantId]);
}

file_put_contents($marker, 'ready');
$response = $kernel->handle($request);
echo 'HTTP_STATUS:' . $response->getStatusCode() . PHP_EOL;
$kernel->terminate($request, $response);
