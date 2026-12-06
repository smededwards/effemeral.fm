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
            TitleCaseFormatter::format('A Dark Poem, Pt. iii: The Messiah Complex'),
        );
    }
}
