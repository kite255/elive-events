<?php

namespace Tests\Unit;

use App\Services\BadgePrintLayout;
use PHPUnit\Framework\TestCase;

class BadgePrintLayoutTest extends TestCase
{
    public function test_portrait_standard_badges_pack_four_per_sheet(): void
    {
        $sheets = (new BadgePrintLayout())->sheets(array_fill(0, 9, ['width' => 80, 'height' => 100]));
        $this->assertSame([4, 4, 1], array_map('count', $sheets));
        $this->assertEquals([0, 86, 0, 86], array_column($sheets[0], 'x'));
        $this->assertEquals([0, 0, 106, 106], array_column($sheets[0], 'y'));
    }

    public function test_landscape_standard_badges_pack_three_per_sheet(): void
    {
        $sheets = (new BadgePrintLayout())->sheets(array_fill(0, 7, ['width' => 80, 'height' => 100]), true);
        $this->assertSame([3, 3, 1], array_map('count', $sheets));
    }

    public function test_mixed_sizes_remain_in_bounds_and_do_not_overlap(): void
    {
        $badges = [];
        foreach (array_merge(array_fill(0, 9, [54, 86]), array_fill(0, 5, [120, 90]), array_fill(0, 7, [80, 100])) as $id => [$width, $height]) {
            $badges[] = compact('id', 'width', 'height');
        }

        foreach ([false, true] as $landscape) {
            $sheets = (new BadgePrintLayout())->sheets($badges, $landscape);
            $this->assertSame(range(0, 20), array_column(array_merge(...$sheets), 'id'));
            foreach ($sheets as $sheet) {
                foreach ($sheet as $i => $a) {
                    $this->assertGreaterThanOrEqual(0, $a['x']);
                    $this->assertGreaterThanOrEqual(0, $a['y']);
                    $this->assertLessThanOrEqual($landscape ? 277 : 190, $a['x'] + $a['width']);
                    $this->assertLessThanOrEqual($landscape ? 189 : 276, $a['y'] + $a['height']);
                    foreach (array_slice($sheet, $i + 1) as $b) {
                        $this->assertTrue($a['x'] + $a['width'] + 6 <= $b['x']
                            || $b['x'] + $b['width'] + 6 <= $a['x']
                            || $a['y'] + $a['height'] + 6 <= $b['y']
                            || $b['y'] + $b['height'] + 6 <= $a['y']);
                    }
                }
            }
        }
    }

    public function test_empty_selection_has_no_sheets(): void
    {
        $this->assertSame([], (new BadgePrintLayout())->sheets([]));
    }

    public function test_oversized_badge_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BadgePrintLayout())->sheets([['width' => 200, 'height' => 100]]);
    }

    public function test_zero_dimension_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BadgePrintLayout())->sheets([['width' => 0, 'height' => 100]]);
    }
}
