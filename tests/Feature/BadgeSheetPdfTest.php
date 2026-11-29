<?php

namespace Tests\Feature;

use App\Services\BadgePrintLayout;
use App\Services\BadgeSheetPdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BadgeSheetPdfTest extends TestCase
{
    private function badges(int $count): array
    {
        Storage::fake('badges');
        Storage::fake('public');
        $image = imagecreatetruecolor(80, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 122, 178));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        $badges = [];
        for ($id = 1; $id <= $count; $id++) {
            $path = "events/1/badges/png/attendee-{$id}-sample.png";
            Storage::disk('badges')->put($path, $png);
            $badges[] = ['path' => $path, 'event_id' => 1, 'attendee_id' => $id, 'width' => 80, 'height' => 100];
        }
        return $badges;
    }

    public function test_pdf_has_expected_page_count_and_physical_paper_size(): void
    {
        $check = new Process(['pdfinfo', '-v']);
        $check->run();
        $this->assertTrue($check->isSuccessful(), 'Install poppler-utils before running PDF integration tests.');
        $badges = $this->badges(5);

        foreach ([false, true] as $landscape) {
            $sheets = app(BadgePrintLayout::class)->sheets($badges, $landscape);
            $pdf = app(BadgeSheetPdf::class)->render($sheets, $landscape, true);
            $this->assertStringStartsWith('%PDF-', $pdf);
            $file = tempnam(sys_get_temp_dir(), 'badge-pdf-test-');
            try {
                file_put_contents($file, $pdf);
                $process = new Process(['pdfinfo', $file], null, ['LC_ALL' => 'C']);
                $process->setTimeout(10);
                $process->mustRun();
                $output = $process->getOutput();
                $this->assertMatchesRegularExpression('/^Pages:\s+2\s*$/m', $output);
                $this->assertSame(1, preg_match('/^Page size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts/m', $output, $matches));
                $this->assertEqualsWithDelta($landscape ? 297 : 210, (float) $matches[1]*25.4/72, .1);
                $this->assertEqualsWithDelta($landscape ? 210 : 297, (float) $matches[2]*25.4/72, .1);
            } finally {
                unlink($file);
            }
        }
    }

    public function test_cross_attendee_image_path_is_rejected(): void
    {
        $badges = $this->badges(1);
        $badges[0]['attendee_id'] = 2;
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Badge image is unavailable.');
        app(BadgeSheetPdf::class)->render(app(BadgePrintLayout::class)->sheets($badges), false, false);
    }

    public function test_missing_image_is_rejected(): void
    {
        $badges = $this->badges(1);
        Storage::disk('badges')->delete($badges[0]['path']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Badge image is unavailable.');
        app(BadgeSheetPdf::class)->render(app(BadgePrintLayout::class)->sheets($badges), false, false);
    }
}
