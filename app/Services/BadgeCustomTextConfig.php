<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BadgeCustomTextConfig
{
    public const MAX_ELEMENTS = 20;

    public const MAX_LENGTH = 250;

    /**
     * Validate and canonicalize independent custom text elements.
     * Coordinates use the designer's vertical centre and horizontal alignment anchor.
     */
    public static function validate(mixed $elements, int $width, int $height): array
    {
        $validated = Validator::make(['custom_texts' => $elements], [
            'custom_texts' => ['present', 'array', 'list', 'max:'.self::MAX_ELEMENTS],
            'custom_texts.*' => ['required', 'array:id,text,x,y,font_family,font_size,min_font_size,font_weight,color,align,uppercase,width'],
            'custom_texts.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'custom_texts.*.text' => ['required', 'string', 'max:'.self::MAX_LENGTH, 'not_regex:/[\x00-\x1F\x7F]/u'],
            'custom_texts.*.x' => ['required', 'integer', 'min:0', 'max:'.$width],
            'custom_texts.*.y' => ['required', 'integer', 'min:0', 'max:'.$height],
            'custom_texts.*.font_family' => ['required', 'in:Bebas Neue,Creato Display,DejaVu Sans'],
            'custom_texts.*.font_size' => ['required', 'integer', 'min:1', 'max:500'],
            'custom_texts.*.min_font_size' => ['required', 'integer', 'min:1', 'max:500'],
            'custom_texts.*.font_weight' => ['required', 'in:400,500,700,800,900'],
            'custom_texts.*.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'custom_texts.*.align' => ['required', 'in:left,center,right'],
            'custom_texts.*.uppercase' => ['required', 'boolean'],
            'custom_texts.*.width' => ['required', 'integer', 'min:1', 'max:'.$width],
        ])->validate()['custom_texts'];

        foreach ($validated as $index => &$element) {
            if ((int) $element['min_font_size'] > (int) $element['font_size']) {
                throw ValidationException::withMessages([
                    "custom_texts.{$index}.min_font_size" => 'Minimum font size cannot exceed font size.',
                ]);
            }
            foreach (['x', 'y', 'font_size', 'min_font_size', 'width'] as $key) {
                $element[$key] = (int) $element[$key];
            }
            $element['id'] = strtolower($element['id']);
            $element['text'] = trim($element['text']);
            $element['font_weight'] = (string) $element['font_weight'];
            $element['uppercase'] = (bool) $element['uppercase'];
        }
        unset($element);

        return $validated;
    }
}
