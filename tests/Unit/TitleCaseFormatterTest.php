<?php

namespace Tests\Unit;

use App\Support\TitleCaseFormatter;
use PHPUnit\Framework\TestCase;

class TitleCaseFormatterTest extends TestCase
{
    public function test_standalone_roman_numerals_remain_uppercase(): void
    {
        $this->assertSame(
            'A Dark Poem, Pt. III: The Messiah Complex',
            TitleCaseFormatter::format('A Dark Poem, Pt. III: The Messiah Complex'),
        );
    }

    public function test_single_letter_tokens_in_contractions_are_not_uppercased(): void
    {
        $this->assertSame(
            "Whatever People Say I Am, That's What I'm Not",
            TitleCaseFormatter::format("Whatever People Say I Am, That's What I'm Not"),
        );
    }
}
