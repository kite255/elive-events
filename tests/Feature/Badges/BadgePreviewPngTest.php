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
    public function test_custom_category_background_is_rendered_at_saved_position(): void
    {
        $template = new BadgeTemplate([
            'width' => 736, 'height' => 1307, 'background_color' => '#FFFFFF',
            'design_config' => [
                'render_mode' => 'custom_v1',
                'canvas' => ['width' => 736, 'height' => 1307],
                'enabled_elements' => ['category'],
                'category' => [
                    'x' => 362, 'y' => 100, 'width' => 633,
                    'font_size' => 32, 'min_font_size' => 14,
                    'font_family' => 'DejaVu Sans', 'font_weight' => '700',
                    'color' => '#FFFFFF', 'background' => '#D6AF0E',
                    'align' => 'center', 'uppercase' => true, 'visible' => true,
                ],
            ],
        ]);
        $sample = new Attendee(['full_name' => 'Sample Attendee']);
        $sample->setRelation('category', new \App\Models\AttendeeCategory(['name' => 'Delegate']));
        $sample->setRelation('badgeType', null);
        $image = new \Imagick();
        $image->readImageBlob(app(BadgeGenerationService::class)->previewPng($template, $sample));
        try {
            $pixel = $image->getImagePixelColor(362, 82)->getColor();
            $this->assertEqualsWithDelta(214, $pixel['r'], 2);
            $this->assertEqualsWithDelta(175, $pixel['g'], 2);
            $this->assertEqualsWithDelta(14, $pixel['b'], 2);
            $this->assertSame(255, $image->getImagePixelColor(362, 400)->getColor()['b']);
        } finally {
            $image->clear();
        }
    }

    public function test_custom_designer_uses_fixed_coordinates_over_stale_flexible_elements(): void
    {
        $page = new class extends \App\Filament\Resources\BadgeTemplates\Pages\DesignBadgeTemplate {
            public function normalizeForTest(array $config): array
            {
                return $this->normalizeDesignConfig($config);
            }
        };
        $config = [
            'render_mode' => 'custom_v1',
            'category' => ['x' => 362, 'y' => 100, 'font_size' => 32, 'background' => '#D6AF0E'],
            'elements' => [['type' => 'category', 'x' => 390, 'y' => 414, 'font_size' => 20]],
        ];
        $normalized = $page->normalizeForTest($config);
        $this->assertSame(362, $normalized['category']['x']);
        $this->assertSame(100, $normalized['category']['y']);
        $this->assertSame(32, $normalized['category']['font_size']);
        $this->assertSame('#D6AF0E', $normalized['category']['background']);
    }

    public function test_two_custom_text_elements_render_in_independent_png_regions(): void
    {
        $base = [
            'x' => 210, 'width' => 300, 'font_size' => 32, 'min_font_size' => 8,
            'font_family' => 'DejaVu Sans', 'font_weight' => '700',
            'align' => 'center', 'uppercase' => false,
        ];
        $template = new BadgeTemplate([
            'width' => 420, 'height' => 620, 'background_color' => '#FFFFFF',
            'design_config' => [
                'render_mode' => 'custom_v1',
                'canvas' => ['width' => 420, 'height' => 620],
                'enabled_elements' => [],
                'custom_texts' => [
                    array_merge($base, ['id' => (string) \Illuminate\Support\Str::uuid(), 'text' => 'Welcome', 'y' => 100, 'color' => '#FF0000']),
                    array_merge($base, ['id' => (string) \Illuminate\Support\Str::uuid(), 'text' => 'Conference', 'y' => 300, 'color' => '#0000FF']),
                ],
            ],
        ]);
        $sample = new Attendee(['full_name' => 'Sample Attendee']);
        $sample->setRelation('category', null);
        $sample->setRelation('badgeType', null);
        $image = new \Imagick();
        $image->readImageBlob(app(BadgeGenerationService::class)->previewPng($template, $sample));
        try {
            $counts = [0, 0];
            foreach ([100, 300] as $index => $center) {
                for ($y = $center - 30; $y <= $center + 30; $y += 2) {
                    for ($x = 60; $x <= 360; $x += 2) {
                        $pixel = $image->getImagePixelColor($x, $y)->getColor();
                        if ($index === 0 ? ($pixel['r'] > 180 && $pixel['g'] < 80 && $pixel['b'] < 80)
                            : ($pixel['b'] > 180 && $pixel['r'] < 80 && $pixel['g'] < 80)) {
                            $counts[$index]++;
                        }
                    }
                }
            }
            $this->assertGreaterThan(20, $counts[0]);
            $this->assertGreaterThan(20, $counts[1]);
            $this->assertSame(255, $image->getImagePixelColor(210, 200)->getColor()['r']);
        } finally {
            $image->clear();
        }
    }

    public function test_custom_svg_text_preserves_content_alignment_and_escaping(): void
    {
        $service = new class extends BadgeGenerationService {
            public function svgForTest(BadgeTemplate $template, Attendee $attendee): string
            {
                return $this->renderDesignedElements($attendee, $this->resolveLayout($template), 420);
            }
        };
        $base = [
            'x' => 210, 'y' => 100, 'width' => 300, 'font_size' => 24,
            'min_font_size' => 8, 'font_family' => 'DejaVu Sans',
            'font_weight' => '700', 'color' => '#007AB2',
            'align' => 'left', 'uppercase' => false,
        ];
        $template = new BadgeTemplate([
            'width' => 420, 'height' => 620,
            'design_config' => [
                'render_mode' => 'custom_v1',
                'canvas' => ['width' => 420, 'height' => 620],
                'enabled_elements' => [],
                'custom_texts' => [
                    array_merge($base, ['id' => (string) \Illuminate\Support\Str::uuid(), 'text' => 'A & <B>']),
                    array_merge($base, ['id' => (string) \Illuminate\Support\Str::uuid(), 'text' => 'welcome', 'x' => 320, 'y' => 300, 'align' => 'right', 'uppercase' => true]),
                ],
            ],
        ]);
        $sample = new Attendee(['full_name' => 'Sample Attendee']);
        $sample->setRelation('category', null);
        $sample->setRelation('badgeType', null);
        $svg = $service->svgForTest($template, $sample);
        $xml = simplexml_load_string('<svg>'.$svg.'</svg>');
        $this->assertNotFalse($xml);
        $this->assertCount(2, $xml->text);
        $this->assertSame('A & <B>', (string) $xml->text[0]);
        $this->assertSame('WELCOME', (string) $xml->text[1]);
        $this->assertSame('start', (string) $xml->text[0]['text-anchor']);
        $this->assertSame('end', (string) $xml->text[1]['text-anchor']);
        $this->assertSame('210', (string) $xml->text[0]['x']);
        $this->assertSame('320', (string) $xml->text[1]['x']);
        $this->assertSame('#007AB2', (string) $xml->text[0]['fill']);
    }
}
