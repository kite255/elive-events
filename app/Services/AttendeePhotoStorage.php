<?php

namespace App\Services;

use App\Models\Attendee;
use Illuminate\Support\Facades\Storage;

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
