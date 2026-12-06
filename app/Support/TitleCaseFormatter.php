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
        $romanNumerals = [];
        $protectedValue = preg_replace_callback(
            '/(?<![\p{L}\'])([IVXLCDM]{2,7})(?![\p{L}\'])/u',
            function (array $matches) use (&$romanNumerals): string {
                $key = "\u{E000}".count($romanNumerals)."\u{E001}";
                $romanNumerals[$key] = $matches[1];

                return $key;
            },
            $value,
        ) ?? $value;
        $title = Str::title($protectedValue);

        return strtr($title, $romanNumerals);
    }
}
