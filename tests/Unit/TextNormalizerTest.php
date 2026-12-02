<?php

namespace Tests\Unit;

use App\Support\TextNormalizer;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    public function test_slang_and_repeated_letters_normalized(): void
    {
        $result = TextNormalizer::cleanNormalize('Bagusss bangeettt', []);

        $this->assertSame('bagus banget', $result);
    }

    public function test_url_is_removed(): void
    {
        $result = TextNormalizer::cleanNormalize('info di https://dinamika.ac.id/info kampusnya bagus', []);

        $this->assertStringNotContainsString('https', $result);
        $this->assertStringContainsString('kampusnya bagus', $result);
    }

    public function test_slang_dictionary_applied(): void
    {
        $result = TextNormalizer::cleanNormalize('gk ada masalah', ['gk' => 'tidak']);

        $this->assertSame('tidak ada masalah', $result);
    }

    public function test_unknown_slang_left_as_is(): void
    {
        $result = TextNormalizer::cleanNormalize('wkwkwk seru banget', ['gk' => 'tidak']);

        $this->assertStringContainsString('wkwk', $result);
    }

    public function test_light_normalize_collapses_newlines_and_preserves_sentence(): void
    {
        $result = TextNormalizer::lightNormalize("Kampus bagus\nsangat  nyaman\r\nuntuk belajar");

        $this->assertSame('Kampus bagus sangat nyaman untuk belajar', $result);
    }
}
