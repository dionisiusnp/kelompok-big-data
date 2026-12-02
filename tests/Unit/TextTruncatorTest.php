<?php

namespace Tests\Unit;

use App\Support\TextTruncator;
use PHPUnit\Framework\TestCase;

class TextTruncatorTest extends TestCase
{
    public function test_short_text_unchanged(): void
    {
        $this->assertSame('Bagus banget', TextTruncator::truncate('Bagus banget'));
    }

    public function test_long_text_truncated_with_marker(): void
    {
        $long = str_repeat('a', 300);

        $result = TextTruncator::truncate($long, 180);

        $this->assertStringEndsWith('… (selengkapnya)', $result);
        $this->assertLessThan(mb_strlen($long), mb_strlen($result));
    }
}
