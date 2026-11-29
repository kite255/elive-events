<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

class BadgeSheetPdf
{
    public function render(array $sheets, bool $landscape, bool $guides): string
    {
        if ($sheets === []) {
            throw new RuntimeException('No printable badges.');
        }

        $mm = 72 / 25.4;
        $directory = sys_get_temp_dir().'/elive-badge-sheet-'.bin2hex(random_bytes(16));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot prepare PDF workspace.');
        }

        $files = [];
        $bytes = 0;
        $pixels = 0;
        try {
            $options = new Options();
            $options->setChroot($directory);
            $options->setIsRemoteEnabled(false);
            $options->setTempDir($directory);
            $pdf = new Dompdf($options);
            $pdf->setPaper([0, 0, ($landscape ? 297 : 210)*$mm, ($landscape ? 210 : 297)*$mm]);
            $pdf->loadHtml('<html><head><style>@page { margin: 0; }</style></head><body></body></html>');
            $pdf->render();
            $canvas = $pdf->getCanvas();

            foreach ($sheets as $index => $sheet) {
                if ($index > 0) {
                    $canvas->new_page();
                }
                foreach ($sheet as $badge) {
                    $path = $badge['path'];
                    if (! BadgeStorage::belongsToAttendee($path, $badge['event_id'], $badge['attendee_id'])
                        || ! BadgeStorage::exists($path)) {
                        throw new RuntimeException('Badge image is unavailable.');
                    }
                    $disk = BadgeStorage::diskFor($path);
                    $size = $disk->size($path);
                    $bytes += $size;
                    if ($size > 8*1024*1024 || $bytes > 32*1024*1024) {
                        throw new RuntimeException('PDF batch is too large. Select fewer badges.');
                    }
                    $source = $disk->get($path);
                    $dimensions = getimagesizefromstring($source);
                    if (! $dimensions || $dimensions[2] !== IMAGETYPE_PNG || $dimensions[0] < 1 || $dimensions[1] < 1) {
                        throw new RuntimeException('Invalid badge PNG.');
                    }
                    $pixels += $dimensions[0]*$dimensions[1];
                    if ($pixels > 80000000) {
                        throw new RuntimeException('PDF batch exceeds the image resolution budget. Select fewer badges.');
                    }
                    $file = $directory.'/'.count($files).'.png';
                    $files[] = $file;
                    if (file_put_contents($file, $source) !== strlen($source)) {
                        throw new RuntimeException('Cannot prepare badge image.');
                    }
                    unset($source);

                    $x = (10+$badge['x'])*$mm;
                    $y = (10+$badge['y'])*$mm;
                    $w = $badge['width']*$mm;
                    $h = $badge['height']*$mm;
                    $scale = min($w/$dimensions[0], $h/$dimensions[1]);
                    $iw = $dimensions[0]*$scale;
                    $ih = $dimensions[1]*$scale;
                    $canvas->image($file, $x+($w-$iw)/2, $y+($h-$ih)/2, $iw, $ih);
                    if ($guides) {
                        $canvas->rectangle($x, $y, $w, $h, [0.45, 0.48, 0.53], .3, [2, 2]);
                    }
                }
            }
            return $canvas->output();
        } finally {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }
}
