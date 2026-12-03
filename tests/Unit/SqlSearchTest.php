<?php

namespace Tests\Unit;

use App\Support\SqlSearch;
use PHPUnit\Framework\TestCase;

class SqlSearchTest extends TestCase
{
    public function test_escape_like_escapes_backslashes_percents_and_underscores(): void
    {
        $this->assertSame('Avanza', SqlSearch::escapeLike('  Avanza  '));
        $this->assertSame('100\\%', SqlSearch::escapeLike('100%'));
        $this->assertSame('car\\_unit', SqlSearch::escapeLike('car_unit'));
        $this->assertSame('path\\\\to\\\\\\%file\\_1', SqlSearch::escapeLike('path\to\%file_1'));
    }

    public function test_contains_pattern_wraps_escaped_term_with_wildcards(): void
    {
        $this->assertSame('%Toyota%', SqlSearch::containsPattern(' Toyota '));
        $this->assertSame('%50\\% off\\_%', SqlSearch::containsPattern('50% off_'));
        $this->assertSame('%\\\\%', SqlSearch::containsPattern('\\'));
    }
}
