<?php

namespace Tests\Feature\Badges;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Services\AttendeePhotoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AttendeePhotoStorageTest extends TestCase
{
    use RefreshDatabase;

    private function participant(): Attendee
    {
        $organization = Organization::create(['name' => 'Photo security']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Photo event', 'status' => Event::STATUS_ACTIVE]);

        return Attendee::create(['event_id' => $event->id, 'full_name' => 'Synthetic participant']);
    }

    public function test_authorized_replacement_and_removal_use_private_storage(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $attendee = $this->participant();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));

        AttendeePhotoStorage::replace($attendee, UploadedFile::fake()->image('first.png', 100, 100));
        $first = $attendee->photo_path;
        $this->assertTrue(AttendeePhotoStorage::belongsToAttendee($attendee, $first));
        Storage::disk('local')->assertExists($first);
        Storage::disk('public')->assertMissing($first);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring(AttendeePhotoStorage::read($attendee))[2]);

        AttendeePhotoStorage::replace($attendee, UploadedFile::fake()->image('second.jpg', 80, 120));
        $second = $attendee->photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        AttendeePhotoStorage::remove($attendee);
        $this->assertNull($attendee->photo_path);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_unrelated_user_and_gate_staff_cannot_change_photo(): void
    {
        Storage::fake('local');
        $attendee = $this->participant();
        foreach ([
            ['is_super_admin' => false, 'is_gate_staff' => false],
            ['is_super_admin' => true, 'is_gate_staff' => true],
        ] as $flags) {
            $this->actingAs(User::factory()->create($flags));
            foreach ([
                fn () => AttendeePhotoStorage::replace($attendee, UploadedFile::fake()->image('photo.jpg')),
                fn () => AttendeePhotoStorage::remove($attendee),
            ] as $action) {
                try {
                    $action();
                    $this->fail('Unauthorized photo modification was accepted.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }
        $this->assertNull($attendee->fresh()->photo_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_invalid_upload_preserves_existing_photo(): void
    {
        Storage::fake('local');
        $attendee = $this->participant();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]));
        AttendeePhotoStorage::replace($attendee, UploadedFile::fake()->image('valid.jpg'));
        $original = $attendee->photo_path;

        foreach ([
            UploadedFile::fake()->createWithContent('invalid.jpg', 'not an image'),
            UploadedFile::fake()->image('large.jpg', 100, 100)->size(5121),
            UploadedFile::fake()->image('wide.jpg', 4001, 10),
        ] as $upload) {
            try {
                AttendeePhotoStorage::replace($attendee, $upload);
                $this->fail('Invalid photograph was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('photo', $exception->errors());
            }
            $this->assertSame($original, $attendee->fresh()->photo_path);
            Storage::disk('local')->assertExists($original);
        }
    }
}
