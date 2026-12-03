<?php

namespace App\Services;

use App\Models\Attendee;
use GdImage;
use RuntimeException;

final class BadgeParticipantPhotoRenderer
{
    /**
     * Produce one bounded transparent PNG tile for both badge output paths.
     *
     * @return array{bytes: string, x: int, y: int, width: int, height: int}|null
     */
    public static function render(Attendee $attendee, array $layout, int $canvasWidth, int $canvasHeight): ?array
    {
        if (data_get($layout, 'render_mode') !== 'custom_v1' || ! data_get($layout, 'participant_photo.enabled')) {
            return null;
        }

        $config = (array) data_get($layout, 'participant_photo');
        $x = (int) ($config['x'] ?? 20);
        $y = (int) ($config['y'] ?? 20);
        $width = (int) ($config['width'] ?? 80);
        $height = (int) ($config['height'] ?? 80);
        $shape = $config['shape'] ?? 'rectangle';
        $fit = $config['fit'] ?? 'cover';
        $border = (int) ($config['border_width'] ?? 0);
        $color = $config['border_color'] ?? '#FFFFFF';
        if ($x < 0 || $y < 0 || $width < 1 || $height < 1
            || $width > 5000 || $height > 5000 || $width * $height > 16000000
            || $x + $width > $canvasWidth || $y + $height > $canvasHeight
            || ! in_array($shape, ['rectangle', 'rounded', 'circle'], true)
            || ($shape === 'circle' && $width !== $height)
            || ! in_array($fit, ['cover', 'contain'], true)
            || $border < 0 || $border > 50 || $border * 2 >= min($width, $height)
            || ! is_string($color) || ! preg_match('/^#[0-9a-fA-F]{6}$/D', $color)) {
            throw new RuntimeException('Participant photograph placement is invalid.');
        }

        $bytes = AttendeePhotoStorage::read($attendee);
        if ($bytes === null && ($config['missing'] ?? 'placeholder') === 'hidden') {
            return null;
        }

        $innerWidth = $width - 2 * $border;
        $innerHeight = $height - 2 * $border;
        $radius = match ($shape) {
            'circle' => $width / 2,
            'rounded' => round(min($width, $height) * 0.12),
            default => 0,
        };

        // Compose the opaque photograph separately and copy only the visible
        // shape into a transparent tile. Do not blend an alpha mask into RGB.
        // GD is already required for the validated photograph upload pipeline.
        $source = $bytes === null ? self::placeholder() : @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            throw new RuntimeException('Participant photograph could not be decoded.');
        }

        $interior = self::canvas($innerWidth, $innerHeight);
        imagefill($interior, 0, 0, 0xDCE4EE);
        self::fit($source, $interior, $innerWidth, $innerHeight, $fit);
        unset($source);

        $tile = self::canvas($width, $height);
        imagealphablending($tile, false);
        imagesavealpha($tile, true);
        imagefill($tile, 0, 0, 0x7F000000);
        $borderColor = hexdec(substr($color, 1));

        // Rasterize the rounded silhouette using horizontal spans. Copies
        // preserve opaque RGB pixels and leave the exterior fully transparent.
        if ($border > 0) {
            for ($row = 0; $row < $height; $row++) {
                [$left, $right] = self::span($width, $height, $radius, $row);
                if ($right >= $left) {
                    imageline($tile, $left, $row, $right, $row, $borderColor);
                }
            }
        }
        for ($row = 0; $row < $innerHeight; $row++) {
            [$left, $right] = self::span($innerWidth, $innerHeight, max(0, $radius - $border), $row);
            if ($right >= $left) {
                imagecopy($tile, $interior, $border + $left, $border + $row, $left, $row, $right - $left + 1, 1);
            }
        }
        unset($interior);

        ob_start();
        try {
            $encoded = imagepng($tile);
            $png = ob_get_contents();
        } finally {
            ob_end_clean();
            unset($tile);
        }
        if (! $encoded || ! is_string($png) || $png === '') {
            throw new RuntimeException('Participant photograph tile could not be encoded.');
        }

        return ['bytes' => $png, 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height];
    }

    private static function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        if (! $image instanceof GdImage) {
            throw new RuntimeException('Participant photograph canvas could not be allocated.');
        }

        return $image;
    }

    private static function placeholder(): GdImage
    {
        $image = self::canvas(100, 100);
        imagefill($image, 0, 0, 0xDCE4EE);
        imagefilledellipse($image, 50, 35, 36, 36, 0x8293AA);
        imagefilledellipse($image, 50, 91, 70, 60, 0x8293AA);

        return $image;
    }

    private static function fit(GdImage $source, GdImage $destination, int $width, int $height, string $fit): void
    {
        $sw = imagesx($source);
        $sh = imagesy($source);
        if ($fit === 'cover') {
            // Crop source coordinates before resampling, bounding allocations.
            $cropWidth = max(1, min($sw, (int) round($sh * $width / $height)));
            $cropHeight = max(1, min($sh, (int) round($sw * $height / $width)));
            $ok = imagecopyresampled($destination, $source, 0, 0,
                intdiv($sw - $cropWidth, 2), intdiv($sh - $cropHeight, 2),
                $width, $height, $cropWidth, $cropHeight);
        } else {
            $scale = min($width / $sw, $height / $sh);
            $dw = max(1, min($width, (int) round($sw * $scale)));
            $dh = max(1, min($height, (int) round($sh * $scale)));
            $ok = imagecopyresampled($destination, $source,
                intdiv($width - $dw, 2), intdiv($height - $dh, 2),
                0, 0, $dw, $dh, $sw, $sh);
        }
        if (! $ok) {
            throw new RuntimeException('Participant photograph could not be resized.');
        }
    }

    /** @return array{int, int} Inclusive bounds of the visible row. */
    private static function span(int $width, int $height, float $radius, int $row): array
    {
        $radius = min($radius, $width / 2, $height / 2);
        if ($radius <= 0) {
            return [0, $width - 1];
        }
        $distance = max(0, $radius - ($row + 0.5), ($row + 0.5) - ($height - $radius));
        $inset = max(0, (int) ceil($radius - sqrt(max(0, $radius * $radius - $distance * $distance)) - 0.5));

        return [$inset, $width - 1 - $inset];
    }
}
