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


    public function test_actual_photo_survives_png_and_pdf_output_at_saved_dimensions(): void
    {
        config(['badges.private_generation' => true]);
        Storage::fake('local');
        Storage::fake('badges');
        $attendee = $this->attendee();
        $attendee->forceFill(['full_name' => 'Synthetic participant']);
        $attendee->setRelation('category', null);
        $attendee->setRelation('badgeType', null);
        $path = AttendeePhotoStorage::directory($attendee).'/'.Str::uuid().'.jpg';
        $source = imagecreatetruecolor(100, 100);
        imagefill($source, 0, 0, imagecolorallocate($source, 208, 32, 32));
        ob_start();
        imagejpeg($source);
        $bytes = ob_get_clean();
        imagedestroy($source);
        Storage::disk('local')->put($path, $bytes);
        $attendee->forceFill(['photo_path' => $path]);

        $template = new \App\Models\BadgeTemplate([
            'event_id' => 9, 'width' => 420, 'height' => 620,
            'background_color' => '#FFFFFF',
            'design_config' => array_merge($this->layout(), [
                'canvas' => ['width' => 420, 'height' => 620],
                'enabled_elements' => [],
            ]),
        ]);
        $service = new class extends \App\Services\BadgeGenerationService {
            public function pdfForTest(string $png, string $pdf): string
            {
                return $this->generatePdfBadge($png, $pdf, 84, 124, true);
            }
        };
        $png = $service->previewPng($template, $attendee);
        $image = imagecreatefromstring($png);
        $this->assertSame(420, imagesx($image));
        $this->assertSame(620, imagesy($image));
        $pixel = imagecolorsforindex($image, imagecolorat($image, 50, 60));
        $this->assertGreaterThan(150, $pixel['red']);
        $this->assertLessThan(80, $pixel['green']);
        imagedestroy($image);

        $pngPath = 'events/9/badges/png/attendee-42-sample.png';
        $pdfPath = 'events/9/badges/pdf/attendee-42-sample.pdf';
        Storage::disk('badges')->put($pngPath, $png);
        $service->pdfForTest($pngPath, $pdfPath);
        $pdf = Storage::disk('badges')->get($pdfPath);
        $this->assertStringStartsWith('%PDF-', $pdf);

        $file = tempnam(sys_get_temp_dir(), 'badge-photo-pdf-');
        try {
            file_put_contents($file, $pdf);
            $process = new \Symfony\Component\Process\Process(['pdfinfo', $file], null, ['LC_ALL' => 'C']);
            $process->setTimeout(10);
            $process->mustRun();
            $this->assertSame(1, preg_match('/^Page size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts/m', $process->getOutput(), $matches));
            $this->assertEqualsWithDelta(84, (float) $matches[1] * 25.4 / 72, .1);
            $this->assertEqualsWithDelta(124, (float) $matches[2] * 25.4 / 72, .1);
            $render = new \Symfony\Component\Process\Process(['pdftoppm', '-r', '127', '-singlefile', '-png', $file, $file]);
            $render->setTimeout(15);
            $render->mustRun();
            $printed = imagecreatefrompng($file.'.png');
            $pixel = imagecolorsforindex($printed, imagecolorat($printed, 50, 60));
            $this->assertGreaterThan(150, $pixel['red']);
            $this->assertLessThan(80, $pixel['green']);
            imagedestroy($printed);
        } finally {
            unlink($file);
            if (is_file($file.'.png')) {
                unlink($file.'.png');
            }
        }
    }

    public function test_invalid_placement_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        BadgeParticipantPhotoRenderer::render($this->attendee(), $this->layout(['x' => 400]), 420, 620);
    }
}
