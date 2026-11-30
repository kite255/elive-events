<?php

namespace App\Services;

use App\Models\Attendee;
use Imagick;
use ImagickDraw;
use ImagickPixel;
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
        $tile = new Imagick();
        $source = new Imagick();
        $mask = new Imagick();
        $draw = new ImagickDraw();
        try {
            $tile->newImage($width, $height, new ImagickPixel('transparent'), 'png');
            $tile->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
            $radius = match ($shape) {
                'circle' => $width / 2,
                'rounded' => round(min($width, $height) * 0.12),
                default => 0,
            };
            $draw->setFillColor(new ImagickPixel($border > 0 ? $color : '#DCE4EE'));
            self::shape($draw, 0, 0, $width, $height, $radius);
            $tile->drawImage($draw);

            if ($bytes !== null) {
                $source->readImageBlob($bytes);
                $source->setIteratorIndex(0);
            } else {
                $source->newImage(100, 100, new ImagickPixel('#DCE4EE'), 'png');
                $placeholder = new ImagickDraw();
                $placeholder->setFillColor(new ImagickPixel('#8293AA'));
                $placeholder->circle(50, 35, 68, 35);
                $placeholder->ellipse(50, 91, 35, 30, 0, 360);
                $source->drawImage($placeholder);
                $placeholder->clear();
            }

            // Normalize the source before compositing; JPEG and PNG may use different colorspaces.
            $source->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            if ($fit === 'cover') {
                $source->cropThumbnailImage($innerWidth, $innerHeight);
            } else {
                $source->resizeImage($innerWidth, $innerHeight, Imagick::FILTER_LANCZOS, 1, true);
            }
            $source->setImagePage(0, 0, 0, 0);

            $interior = new Imagick();
            $clip = new ImagickDraw();
            try {
                $interior->newImage($innerWidth, $innerHeight, new ImagickPixel('#DCE4EE'), 'png');
                $interior->compositeImage($source, Imagick::COMPOSITE_OVER,
                    (int) floor(($innerWidth - $source->getImageWidth()) / 2),
                    (int) floor(($innerHeight - $source->getImageHeight()) / 2));
                $mask->newImage($innerWidth, $innerHeight, new ImagickPixel('transparent'), 'png');
                $clip->setFillColor(new ImagickPixel('white'));
                self::shape($clip, 0, 0, $innerWidth, $innerHeight, max(0, $radius - $border));
                $mask->drawImage($clip);
                $mask->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
                $interior->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
                $interior->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
                $tile->compositeImage($interior, Imagick::COMPOSITE_OVER, $border, $border);
            } finally {
                $interior->clear();
                $clip->clear();
            }

            $tile->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            $tile->stripImage();

            return ['bytes' => $tile->getImageBlob(), 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height];
        } finally {
            $tile->clear();
            $source->clear();
            $mask->clear();
            $draw->clear();
        }
    }

    private static function shape(ImagickDraw $draw, int $x, int $y, int $width, int $height, float $radius): void
    {
        if ($radius > 0) {
            $draw->roundRectangle($x, $y, $x + $width - 1, $y + $height - 1, $radius, $radius);
        } else {
            $draw->rectangle($x, $y, $x + $width - 1, $y + $height - 1);
        }
    }
}
