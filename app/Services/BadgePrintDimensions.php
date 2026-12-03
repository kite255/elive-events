<?php

namespace App\Services;

use App\Models\Attendee;
use Symfony\Component\Process\Process;

class BadgePrintDimensions
{
    public function resolve(Attendee $attendee): ?array
    {
        $width = $attendee->badge_print_width_mm;
        $height = $attendee->badge_print_height_mm;
        if ($width !== null || $height !== null) {
            return $this->validated($width, $height);
        }

        $path = $attendee->badgePdfPath();
        if (! BadgeStorage::belongsToAttendee($path, (int) $attendee->event_id, (int) $attendee->id)) {
            return null;
        }

        try {
            $disk = BadgeStorage::diskFor($path);
            if (! $disk->exists($path) || $disk->size($path) > 20 * 1024 * 1024) {
                return null;
            }

            $process = new Process(['pdfinfo', '-box', $disk->path($path)], null, ['LC_ALL' => 'C']);
            $process->setTimeout(3);
            $process->run();
            return $process->isSuccessful() ? $this->fromPdfInfo($process->getOutput()) : null;
        } catch (\Throwable $exception) {
            return null;
        }
    }

    public function fromPdfInfo(string $output): ?array
    {
        if (! preg_match('/^Pages:\s+1\s*$/m', $output)
            || ! preg_match('/^Page rot:\s+0\s*$/m', $output)
            || ! preg_match('/^Page size:\s+([0-9.]+)\s+x\s+([0-9.]+)\s+pts\b/m', $output, $match)) {
            return null;
        }

        return $this->validated(round((float) $match[1] * 25.4 / 72, 2), round((float) $match[2] * 25.4 / 72, 2));
    }

    private function validated(mixed $width, mixed $height): ?array
    {
        if (! is_numeric($width) || ! is_numeric($height)
            || ! is_finite((float) $width) || ! is_finite((float) $height)
            || (float) $width <= 0 || (float) $height <= 0) {
            return null;
        }

        return ['width' => (float) $width, 'height' => (float) $height];
    }
}
