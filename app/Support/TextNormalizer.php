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
        return self::explainCleanNormalize($text, $slangMap)['final'];
    }

    /**
     * Same rules as cleanNormalize(), but also reports what changed at each
     * step — used by the admin pipeline-trace page so cleaning isn't a black
     * box. Single source of truth: cleanNormalize() just reads ['final'].
     */
    public static function explainCleanNormalize(string $text, array $slangMap): array
    {
        preg_match_all('/https?:\/\/\S+/u', $text, $urlMatches);

        $lower = mb_strtolower($text);
        $noNewline = str_replace(["\r\n", "\r", "\n"], ' ', $lower);
        $noUrl = preg_replace('/https?:\/\/\S+/u', '', $noNewline);

        preg_match_all('/[^\p{L}\p{N}\s]/u', $noUrl, $symbolMatches);

        $noPunct = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $noUrl);
        $wordsBeforeCompress = preg_split('/\s+/u', trim($noPunct), -1, PREG_SPLIT_NO_EMPTY);

        $repeatedLetterFixes = [];
        $wordsAfterCompress = [];
        foreach ($wordsBeforeCompress as $word) {
            $compressed = preg_replace('/([a-z])\1+/u', '$1', $word);
            if ($compressed !== $word) {
                $repeatedLetterFixes[$word] = $compressed;
            }
            $wordsAfterCompress[] = $compressed;
        }

        $slangReplacements = [];
        $finalWords = [];
        foreach ($wordsAfterCompress as $word) {
            $mapped = $slangMap[$word] ?? $word;
            if ($mapped !== $word) {
                $slangReplacements[$word] = $mapped;
            }
            $finalWords[] = $mapped;
        }

        return [
            'urls_removed' => array_values(array_unique($urlMatches[0] ?? [])),
            'stripped_characters' => array_values(array_unique($symbolMatches[0] ?? [])),
            'repeated_letter_fixes' => $repeatedLetterFixes,
            'slang_replacements' => $slangReplacements,
            'final' => trim(implode(' ', $finalWords)),
        ];
    }
}
