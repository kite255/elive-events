<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class BadgeStorage
{
    public static function diskFor(string $path): FilesystemAdapter
    {
        $private = Storage::disk('badges');

        return $private->exists($path) ? $private : Storage::disk('public');
    }

    public static function exists(?string $path): bool
    {
        return filled($path) && self::diskFor($path)->exists($path);
    }
}
