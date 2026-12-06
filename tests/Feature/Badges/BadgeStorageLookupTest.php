<?php

namespace Tests\Feature\Badges;

use App\Services\BadgeStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class BadgeStorageLookupTest extends TestCase
{
    public function test_private_badge_is_checked_only_once(): void
    {
        $path = 'events/1/badges/svg/attendee-1-test.svg';

        $private = Mockery::mock(FilesystemAdapter::class);

        $private->shouldReceive('exists')
            ->once()
            ->with($path)
            ->andReturn(true);

        Storage::shouldReceive('disk')
            ->once()
            ->with('badges')
            ->andReturn($private);

        Storage::shouldReceive('disk')
            ->with('public')
            ->never();

        $this->assertTrue(BadgeStorage::exists($path));
    }

    public function test_legacy_public_badge_remains_available(): void
    {
        Storage::fake('badges');
        Storage::fake('public');

        $path = 'events/1/badges/svg/attendee-1-test.svg';

        Storage::disk('public')->put($path, '<svg/>');

        $this->assertTrue(BadgeStorage::exists($path));
    }

    public function test_missing_badge_returns_false(): void
    {
        Storage::fake('badges');
        Storage::fake('public');

        $this->assertFalse(
            BadgeStorage::exists(
                'events/1/badges/svg/attendee-1-missing.svg'
            )
        );
    }

    public function test_empty_badge_path_does_not_access_storage(): void
    {
        Storage::shouldReceive('disk')->never();

        $this->assertFalse(BadgeStorage::exists(null));
        $this->assertFalse(BadgeStorage::exists(''));
    }
}
