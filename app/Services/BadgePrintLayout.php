<?php

namespace App\Services;

use InvalidArgumentException;

class BadgePrintLayout
{
    public const GAP_MM = 6;

    /**
     * Pack in input order, without rotation or splitting badges across sheets.
     */
    public function sheets(array $badges, bool $landscape = false): array
    {
        // Leave 1mm vertical tolerance for browser print rounding.
        $usableWidth = $landscape ? 277 : 190;
        $usableHeight = $landscape ? 189 : 276;
        $sheets = [];
        $sheet = [];
        $x = $y = $rowHeight = 0.0;

        foreach ($badges as $badge) {
            $width = (float) $badge['width'];
            $height = (float) $badge['height'];
            if (! is_finite($width) || ! is_finite($height)
                || $width <= 0 || $height <= 0
                || $width > $usableWidth || $height > $usableHeight) {
                throw new InvalidArgumentException('A badge does not fit on the selected A4 sheet.');
            }

            if ($x + $width > $usableWidth + 0.00001) {
                $x = 0;
                $y += $rowHeight + self::GAP_MM;
                $rowHeight = 0;
            }

            if ($y + $height > $usableHeight + 0.00001) {
                $sheets[] = $sheet;
                $sheet = [];
                $x = $y = $rowHeight = 0;
            }

            $sheet[] = array_merge($badge, ['x' => $x, 'y' => $y]);
            $x += $width + self::GAP_MM;
            $rowHeight = max($rowHeight, $height);
        }

        if ($sheet !== []) {
            $sheets[] = $sheet;
        }

        return $sheets;
    }
}
