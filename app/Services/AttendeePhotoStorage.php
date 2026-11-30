<?php

namespace App\Services;

use App\Models\Attendee;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use App\Filament\Resources\Attendees\AttendeeResource;

final class AttendeePhotoStorage
{
    public static function directory(Attendee $attendee): string
    {
        return 'attendee-photos/'.(int) $attendee->event_id.'/'.(int) $attendee->getKey();
    }

    public static function belongsToAttendee(Attendee $attendee, mixed $path): bool
    {
        if (! $attendee->exists || (int) $attendee->event_id < 1 || (int) $attendee->getKey() < 1 || ! is_string($path)) {
            return false;
        }

        return preg_match('~\A'.preg_quote(self::directory($attendee), '~').'/[a-f0-9-]{36}\.(?:jpg|png|webp)\z~D', $path) === 1;
    }

    public static function replace(Attendee $attendee, UploadedFile $upload): void
    {
        abort_unless($attendee->exists && AttendeeResource::canEdit($attendee), 403);
        $bytes = $upload->isValid() && $upload->getSize() <= 5 * 1024 * 1024
            ? file_get_contents($upload->getPathname()) : false;
        $image = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
        if (! $image || ! in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $image[0] < 1 || $image[1] < 1 || $image[0] > 4000 || $image[1] > 4000
            || $image[0] * $image[1] > 12000000) {
            throw ValidationException::withMessages(['photo' => 'Upload a JPEG, PNG or WebP image up to 5 MB and 12 megapixels.']);
        }

        // Decode and re-encode to remove original metadata and reject corrupt images.
        $decoded = @imagecreatefromstring($bytes);
        if ($decoded === false) {
            throw ValidationException::withMessages(['photo' => 'The image could not be decoded.']);
        }
        ob_start();
        try {
            $encoded = imagejpeg($decoded, null, 90);
            $clean = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($decoded);
        }
        if (! $encoded || ! is_string($clean) || strlen($clean) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['photo' => 'The processed photograph is too large.']);
        }
        $path = self::directory($attendee).'/'.Str::uuid().'.jpg';
        $disk = Storage::disk('local');
        if (! $disk->put($path, $clean, 'private')) {
            throw new \RuntimeException('Unable to store participant photograph.');
        }
        try {
            $old = DB::transaction(function () use ($attendee, $path) {
                $locked = Attendee::query()->whereKey($attendee->getKey())->lockForUpdate()->firstOrFail();
                abort_unless((int) $locked->event_id === (int) $attendee->event_id && AttendeeResource::canEdit($locked), 403);
                $old = $locked->photo_path;
                $locked->forceFill(['photo_path' => $path])->saveOrFail();

                return $old;
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
        if (self::belongsToAttendee($attendee, $old)) {
            $disk->delete($old);
        }
        $attendee->refresh();
    }

    public static function remove(Attendee $attendee): void
    {
        abort_unless($attendee->exists && AttendeeResource::canEdit($attendee), 403);
        $old = DB::transaction(function () use ($attendee) {
            $locked = Attendee::query()->whereKey($attendee->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $locked->event_id === (int) $attendee->event_id && AttendeeResource::canEdit($locked), 403);
            $old = $locked->photo_path;
            $locked->forceFill(['photo_path' => null])->saveOrFail();

            return $old;
        });
        if (self::belongsToAttendee($attendee, $old)) {
            Storage::disk('local')->delete($old);
        }
        $attendee->refresh();
    }

    public static function read(Attendee $attendee): ?string
    {
        $path = $attendee->photo_path;
        if (! self::belongsToAttendee($attendee, $path)) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path) || $disk->size($path) > 5 * 1024 * 1024) {
            return null;
        }

        $bytes = $disk->get($path);
        if (! is_string($bytes) || strlen($bytes) > 5 * 1024 * 1024) {
            return null;
        }

        $image = @getimagesizefromstring($bytes);
        if (! $image || ! in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $image[0] < 1 || $image[1] < 1 || $image[0] > 4000 || $image[1] > 4000
            || $image[0] * $image[1] > 12000000) {
            return null;
        }

        return $bytes;
    }
}
