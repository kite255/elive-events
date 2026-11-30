<?php

namespace Tests\Feature\Badges;

use App\Models\Attendee;
use App\Services\AttendeePhotoStorage;
use App\Services\BadgeParticipantPhotoRenderer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Imagick;
use RuntimeException;
use Tests\TestCase;

class BadgeParticipantPhotoRendererTest extends TestCase
{
    private function attendee(): Attendee
    {
        $attendee = new Attendee();
        $attendee->forceFill(['id' => 42, 'event_id' => 9]);
        $attendee->exists = true;

        return $attendee;
    }

    private function layout(array $overrides = []): array
    {
        return ['render_mode' => 'custom_v1', 'participant_photo' => array_replace([
            'enabled' => true, 'x' => 10, 'y' => 20, 'width' => 80, 'height' => 80,
            'shape' => 'circle', 'fit' => 'cover', 'border_width' => 3,
            'border_color' => '#FF9800', 'missing' => 'placeholder',
        ], $overrides)];
    }

    public function test_photo_path_is_scoped_to_exact_event_and_attendee(): void
    {
        $attendee = $this->attendee();
        $name = Str::uuid().'.jpg';
        $this->assertTrue(AttendeePhotoStorage::belongsToAttendee($attendee, 'attendee-photos/9/42/'.$name));
        foreach (['attendee-photos/8/42/', 'attendee-photos/9/43/', 'attendee-photos/9/42/../'] as $directory) {
            $this->assertFalse(AttendeePhotoStorage::belongsToAttendee($attendee, $directory.$name));
        }
    }

    public function test_disabled_and_hidden_missing_photos_do_not_render(): void
    {
        $attendee = $this->attendee();
        $this->assertNull(BadgeParticipantPhotoRenderer::render($attendee, $this->layout(['enabled' => false]), 420, 620));
        $this->assertNull(BadgeParticipantPhotoRenderer::render($attendee, $this->layout(['missing' => 'hidden']), 420, 620));
    }

    public function test_placeholder_tile_has_expected_dimensions_and_transparent_corners(): void
    {
        $tile = BadgeParticipantPhotoRenderer::render($this->attendee(), $this->layout(), 420, 620);
        $this->assertNotNull($tile);
        $this->assertSame([10, 20, 80, 80], [$tile['x'], $tile['y'], $tile['width'], $tile['height']]);
        $image = new Imagick();
        try {
            $image->readImageBlob($tile['bytes']);
            $this->assertSame(80, $image->getImageWidth());
            $this->assertSame(80, $image->getImageHeight());
            $this->assertLessThan(0.1, $image->getImagePixelColor(0, 0)->getColor(true)['a']);
            $this->assertGreaterThan(0.9, $image->getImagePixelColor(40, 40)->getColor(true)['a']);
        } finally {
            $image->clear();
        }
    }

    public function test_valid_private_image_is_used_and_foreign_image_is_not_read(): void
    {
        Storage::fake('local');
        $attendee = $this->attendee();
        $path = AttendeePhotoStorage::directory($attendee).'/'.Str::uuid().'.jpg';
        $image = new Imagick();
        $image->newImage(100, 60, '#D02020', 'jpeg');
        $bytes = $image->getImageBlob();
        $image->clear();
        $fixture = new Imagick();
        $fixture->readImageBlob($bytes);
        $fixturePixel = $fixture->getImagePixelColor(50, 30)->getColor();
        $fixture->clear();
        $this->assertGreaterThan(150, $fixturePixel['r'], 'Fixture JPEG red channel');
        $this->assertLessThan(80, $fixturePixel['g'], 'Fixture JPEG green channel');
        Storage::disk('local')->put($path, $bytes);
        $attendee->forceFill(['photo_path' => $path]);
        $this->assertSame($bytes, AttendeePhotoStorage::read($attendee));
        $tile = BadgeParticipantPhotoRenderer::render($attendee, $this->layout(), 420, 620);
        // Use a fresh decoder rather than reusing the fixture encoder.
        $image = new Imagick();
        $image->readImageBlob($tile['bytes']);
        $pixel = $image->getImagePixelColor(40, 40)->getColor();
        $this->assertGreaterThan(150, $pixel['r']);
        $this->assertLessThan(80, $pixel['g']);
        $image->clear();
        $attendee->forceFill(['event_id' => 10]);
        $this->assertNull(AttendeePhotoStorage::read($attendee));
    }

    public function test_invalid_placement_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        BadgeParticipantPhotoRenderer::render($this->attendee(), $this->layout(['x' => 400]), 420, 620);
    }
}
