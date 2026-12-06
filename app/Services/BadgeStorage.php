<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class BadgeStorage
{
    public static function belongsToAttendee(?string $path, int $eventId, int $attendeeId): bool
    {
        if ($path === null || $eventId <= 0 || $attendeeId <= 0) {
            return false;
        }

        return preg_match(
            '~\Aevents/'.$eventId.'/badges/(png|pdf|svg)/attendee-'.$attendeeId.'-[\p{L}\p{N}_-]+\.\1\z~u',
            $path
        ) === 1;
    }

    public static function diskFor(string $path): FilesystemAdapter
    {
        $private = Storage::disk('badges');

        return $private->exists($path) ? $private : Storage::disk('public');
    }

    public static function exists(?string $path): bool
    {
        if (blank($path)) {
            return false;
        }

        return Storage::disk('badges')->exists($path)
            || Storage::disk('public')->exists($path);
    }
}
