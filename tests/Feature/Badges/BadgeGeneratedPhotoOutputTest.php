<?php

namespace Tests\Feature\Badges;

use App\Models\Attendee;
use App\Services\AttendeePhotoStorage;
use App\Services\BadgeParticipantPhotoRenderer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BadgeGeneratedPhotoOutputTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private function layout(array $overrides = []): array
    {
        return ['render_mode' => 'custom_v1', 'participant_photo' => array_replace([
            'enabled' => true, 'x' => 10, 'y' => 20, 'width' => 80, 'height' => 80,
            'shape' => 'circle', 'fit' => 'cover', 'border_width' => 3,
            'border_color' => '#FF9800', 'missing' => 'placeholder',
        ], $overrides)];
    }


    public function test_generated_svg_contains_private_photo_and_png_qr_decodes_to_attendee(): void
    {
        config(['badges.private_generation' => true]);
        Storage::fake('local');
        Storage::fake('badges');
        Storage::fake('public');
        $organization = \App\Models\Organization::create(['name' => 'Synthetic badge output']);
        $event = \App\Models\Event::create([
            'organization_id' => $organization->id, 'name' => 'Synthetic output event',
            'status' => \App\Models\Event::STATUS_ACTIVE,
        ]);
        $attendee = Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic badge participant', 'status' => 'registered']);
        $path = AttendeePhotoStorage::directory($attendee).'/'.Str::uuid().'.jpg';
        $source = imagecreatetruecolor(100, 100);
        imagefill($source, 0, 0, imagecolorallocate($source, 208, 32, 32));
        ob_start();
        imagejpeg($source);
        $bytes = ob_get_clean();
        imagedestroy($source);
        Storage::disk('local')->put($path, $bytes);
        $attendee->forceFill(['photo_path' => $path])->save();
        \App\Models\BadgeTemplate::create([
            'event_id' => $event->id, 'name' => 'Private output fixture',
            'width' => 420, 'height' => 620, 'is_active' => true, 'is_default' => true,
            'background_color' => '#FFFFFF',
            'design_config' => array_merge($this->layout(), [
                'canvas' => ['width' => 420, 'height' => 620, 'print_width_mm' => 84, 'print_height_mm' => 124],
                'enabled_elements' => ['qr_code'],
                'qr_code' => ['x' => 100, 'y' => 300, 'size' => 220, 'visible' => true],
            ]),
        ]);
        $service = new class extends \App\Services\BadgeGenerationService {
            protected function triggerBadgeReadyCommunication(Attendee $attendee): void
            {
                // Output acceptance must not send communications.
            }
        };
        $pngPath = $service->generateForAttendee($attendee);
        $svgPath = str_replace(['/png/', '.png'], ['/svg/', '.svg'], $pngPath);
        $pdfPath = str_replace(['/png/', '.png'], ['/pdf/', '.pdf'], $pngPath);
        Storage::disk('badges')->assertExists([$pngPath, $svgPath, $pdfPath]);
        Storage::disk('public')->assertMissing([$pngPath, $svgPath, $pdfPath, $path]);
        $svg = simplexml_load_string(Storage::disk('badges')->get($svgPath));
        $this->assertNotFalse($svg);
        $svg->registerXPathNamespace('s', 'http://www.w3.org/2000/svg');
        $photos = $svg->xpath('//s:image[@x="10" and @y="20" and @width="80" and @height="80"]');
        $this->assertCount(1, $photos);
        $uri = (string) $photos[0]->attributes('http://www.w3.org/1999/xlink')->href;
        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $image = imagecreatefromstring(base64_decode(substr($uri, strlen('data:image/png;base64,')), true));
        $pixel = imagecolorsforindex($image, imagecolorat($image, 40, 40));
        $this->assertGreaterThan(150, $pixel['red']);
        $this->assertLessThan(80, $pixel['green']);
        imagedestroy($image);

        $token = app(\App\Services\QrTokenService::class)->getTokenForAttendee($attendee);
        $process = new \Symfony\Component\Process\Process(['zbarimg', '--quiet', '--raw', Storage::disk('badges')->path($pngPath)]);
        $process->setTimeout(15);
        $process->mustRun();
        $this->assertSame(url('/check-in/'.$token), trim($process->getOutput()));
        $this->assertSame($attendee->id, app(\App\Services\QrTokenService::class)->findAttendeeByToken($token)->id);
        $this->assertSame('generated', $attendee->fresh()->badge_status);

        $attendee->refresh();
        $this->assertNotEmpty($attendee->public_token);
        foreach (['png' => $pngPath, 'pdf' => $pdfPath, 'original' => $svgPath] as $format => $file) {
            $response = $this->get(route('public.attendees.badge', ['token' => $attendee->public_token]).'?'.http_build_query(['format' => $format]));
            $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertSame(hash('sha256', Storage::disk('badges')->get($file)), hash('sha256', $response->streamedContent()), 'Unexpected badge bytes for '.$format);
        }
        $this->get(route('public.attendees.badge', ['token' => (string) Str::uuid()]))->assertNotFound();
        $this->get(route('public.attendees.badge', ['token' => $attendee->public_token]).'?format=photo')->assertNotFound();

        $other = Attendee::create(['event_id' => $event->id, 'full_name' => 'Other attendee', 'status' => 'registered']);
        $other->forceFill(['badge_path' => $svgPath])->save();
        $this->assertNull($other->badgeSvgPath());
        $this->get(route('public.attendees.badge', ['token' => $other->public_token]))->assertNotFound();

        $otherEvent = \App\Models\Event::create([
            'organization_id' => $organization->id, 'name' => 'Other output event',
            'status' => \App\Models\Event::STATUS_ACTIVE,
        ]);
        $foreign = Attendee::create(['event_id' => $otherEvent->id, 'full_name' => 'Other event attendee', 'status' => 'registered']);
        $foreign->forceFill(['badge_path' => $svgPath])->save();
        $this->get(route('public.attendees.badge', ['token' => $foreign->public_token]))->assertNotFound();
        $attendee->forceFill(['status' => 'cancelled'])->save();
        $this->get(route('public.attendees.badge', ['token' => $attendee->public_token]))->assertForbidden();
    }
}
