<?php

namespace Tests\Feature\Badges;

use App\Models\Attendee;
use App\Models\BadgeTemplate;
use App\Services\BadgeGenerationService;
use Tests\TestCase;

class BadgePreviewPngTest extends TestCase
{
    public function test_sample_qr_renders_in_png_preview_without_persisting_attendee(): void
    {
        $this->assertTrue(extension_loaded('imagick'), 'Badge PNG regression requires Imagick.');

        $template = new BadgeTemplate([
            'name' => 'Preview regression',
            'width' => 736,
            'height' => 1307,
            'background_color' => '#F8FAFC',
            'design_config' => [
                'render_mode' => 'custom_v1',
                'canvas' => ['width' => 736, 'height' => 1307],
                'enabled_elements' => ['qr_code'],
                'qr_code' => ['x' => 200, 'y' => 900, 'size' => 200, 'visible' => true],
            ],
        ]);

        $sample = new Attendee(['full_name' => 'Sample Attendee']);
        $sample->setRelation('category', null);
        $sample->setRelation('badgeType', null);

        $png = app(BadgeGenerationService::class)->previewPng($template, $sample);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $size = getimagesizefromstring($png);
        $this->assertSame(736, $size[0]);
        $this->assertSame(1307, $size[1]);
        $this->assertFalse($sample->exists);
    }
}
