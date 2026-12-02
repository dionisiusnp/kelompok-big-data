<?php

namespace App\Support;

class TextTruncator
{
    private const DEFAULT_LIMIT = 180;

    public static function truncate(string $text, int $limit = self::DEFAULT_LIMIT): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, $limit).'… (selengkapnya)';
    }
}
