<?php

namespace Tests\Feature\Badges;

use App\Services\BadgeCustomTextConfig;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BadgeCustomTextConfigTest extends TestCase
{
    private function element(array $overrides = []): array
    {
        return array_replace([
            'id' => (string) Str::uuid(),
            'text' => 'Conference 2026',
            'x' => 210,
            'y' => 100,
            'font_family' => 'Bebas Neue',
            'font_size' => 24,
            'min_font_size' => 8,
            'font_weight' => '700',
            'color' => '#FFFFFF',
            'align' => 'center',
            'uppercase' => false,
            'width' => 300,
        ], $overrides);
    }

    public function test_empty_collection_and_independent_elements_are_supported(): void
    {
        $this->assertSame([], BadgeCustomTextConfig::validate([], 420, 620));
        $first = $this->element();
        $second = $this->element(['text' => '  Welcome  ', 'x' => '90', 'uppercase' => '1']);
        $saved = BadgeCustomTextConfig::validate([$first, $second], 420, 620);
        $this->assertSame($first, $saved[0]);
        $this->assertSame('Welcome', $saved[1]['text']);
        $this->assertSame(90, $saved[1]['x']);
        $this->assertTrue($saved[1]['uppercase']);
        $this->assertNotSame($saved[0]['id'], $saved[1]['id']);
    }

    public function test_invalid_elements_are_rejected(): void
    {
        foreach ([
            ['text' => str_repeat('a', 251)],
            ['text' => "one\ntwo"],
            ['x' => 421],
            ['y' => -1],
            ['width' => 421],
            ['min_font_size' => 25],
            ['font_family' => 'Unknown'],
            ['color' => 'red'],
            ['align' => 'invalid'],
            ['unknown' => 'unexpected'],
        ] as $overrides) {
            try {
                BadgeCustomTextConfig::validate([$this->element($overrides)], 420, 620);
                $this->fail('Invalid custom text was accepted.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
    }

    public function test_duplicate_identifiers_are_rejected(): void
    {
        $element = $this->element();
        $this->expectException(ValidationException::class);
        BadgeCustomTextConfig::validate([$element, $element], 420, 620);
    }

    public function test_element_limit_is_enforced(): void
    {
        $elements = array_map(fn () => $this->element(), range(1, 21));
        $this->expectException(ValidationException::class);
        BadgeCustomTextConfig::validate($elements, 420, 620);
    }
}
