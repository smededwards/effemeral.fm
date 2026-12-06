<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Formats catalogue titles for presentation without changing stored source values.
 */
final class TitleCaseFormatter
{
    /**
     * Apply title casing while preserving standalone Roman numerals.
     *
     * @param  string  $value  The source title.
     * @return string The formatted title.
     */
    public static function format(string $value): string
    {
        $title = Str::title($value);

        return preg_replace_callback(
            '/(?<!\p{L})([IVXLCDM]{1,7})(?!\p{L})/iu',
            fn (array $matches): string => strtoupper($matches[1]),
            $title,
        ) ?? $title;
    }
}
