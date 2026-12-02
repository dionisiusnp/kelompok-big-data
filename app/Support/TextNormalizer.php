<?php

namespace App\Support;

class TextNormalizer
{
    public static function lightNormalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\n"], ' ', $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public static function cleanNormalize(string $text, array $slangMap): string
    {
        $text = mb_strtolower($text);
        $text = str_replace(["\r\n", "\r", "\n"], ' ', $text);
        $text = preg_replace('/https?:\/\/\S+/u', '', $text);
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/([a-z])\1+/u', '$1', $text);

        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_map(
            fn (string $word) => $slangMap[$word] ?? $word,
            $words
        );

        return trim(implode(' ', $words));
    }
}
