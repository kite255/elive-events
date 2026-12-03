<?php

// Standalone synthetic fixture for an isolated GitHub-hosted browser job.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = config('database.connections.sqlite.database');
$expected = getenv('RUNNER_TEMP').'/elive-badge-browser.sqlite';
if (getenv('GITHUB_ACTIONS') !== 'true' || ! app()->environment('local')
    || config('database.default') !== 'sqlite' || $db !== $expected
    || ! is_file($expected) || config('app.url') !== 'http://127.0.0.1:8000') {
    throw new RuntimeException('Browser fixture requires isolated CI database and loopback URL.');
}
$password = getenv('BADGE_BROWSER_PASSWORD');
if (! is_string($password) || strlen($password) < 24) {
    throw new RuntimeException('Missing ephemeral browser password.');
}
\App\Models\User::factory()->create([
    'name' => 'Browser Test Administrator',
    'email' => 'badge-browser@example.invalid',
    'password' => \Illuminate\Support\Facades\Hash::make($password),
    'is_super_admin' => true,
]);
// Exercise an existing legacy artwork path outside the per-template upload directory.
$artwork = 'badge-template-backgrounds/browser-existing.png';
$image = imagecreatetruecolor(420, 620);
imagefill($image, 0, 0, imagecolorallocate($image, 22, 25, 67));
ob_start();
imagepng($image);
$bytes = ob_get_clean();
imagedestroy($image);
\Illuminate\Support\Facades\Storage::disk('public')->put($artwork, $bytes);
$template = \App\Models\BadgeTemplate::create([
    'name' => 'Browser Test Badge',
    'width' => 420, 'height' => 620, 'background_color' => '#161943',
    'is_active' => true, 'is_default' => false,
    'background_image_path' => $artwork,
    'design_config' => [
        'render_mode' => 'custom_v1',
        'canvas' => ['width' => 420, 'height' => 620, 'print_width_mm' => 80, 'print_height_mm' => 100],
        'enabled_elements' => ['name', 'category', 'qr_code'],
        'name' => ['x' => 210, 'y' => 220, 'font_size' => 30, 'min_font_size' => 8, 'width' => 360, 'color' => '#FFFFFF'],
        'category' => ['x' => 210, 'y' => 315, 'font_size' => 18],
        'qr_code' => ['x' => 150, 'y' => 450, 'size' => 120],
    ],
]);
file_put_contents(getenv('RUNNER_TEMP').'/badge-browser-url.txt',
    \App\Filament\Resources\BadgeTemplates\BadgeTemplateResource::getUrl('design', ['record' => $template], panel: 'admin'));

$organization = \App\Models\Organization::create(['name' => 'Browser photo organization']);
$event = \App\Models\Event::create([
    'organization_id' => $organization->id, 'name' => 'Browser photo event',
    'status' => \App\Models\Event::STATUS_ACTIVE,
]);
$attendee = \App\Models\Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic photo participant']);
file_put_contents(getenv('RUNNER_TEMP').'/attendee-photo-url.txt',
    \App\Filament\Resources\Attendees\AttendeeResource::getUrl('edit', ['record' => $attendee, 'event_id' => $event->id], panel: 'admin'));
foreach (['first' => [208, 32, 32], 'second' => [32, 32, 208]] as $name => $rgb) {
    $image = imagecreatetruecolor(120, 120);
    imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
    imagepng($image, getenv('RUNNER_TEMP').'/attendee-photo-'.$name.'.png');
    imagedestroy($image);
}
