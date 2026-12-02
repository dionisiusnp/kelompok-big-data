<?php

namespace App\Support;

class NamesMasker
{
    /**
     * "Budi Santoso" -> "B.S." — overview §7 Non-Fungsional: nama reviewer
     * disamarkan (inisial) di dashboard, slide, dan laporan.
     */
    public static function maskReviewerName(?string $name): string
    {
        if ($name === null || trim($name) === '') {
            return 'Anonim';
        }

        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        $initials = array_map(
            fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)).'.',
            $words
        );

        return implode('', $initials);
    }

    /**
     * Masks mentions of staff/lecturers in free-text reviews, e.g.
     * "Dosen Bambang Suprapto kurang jelas" -> "Dosen B.S. kurang jelas".
     *
     * There is no verified staff/lecturer directory available (see
     * docs/overview.md §14 Pertanyaan Terbuka) — this is a best-effort
     * heuristic keyed on honorific prefixes (Dosen/Pak/Bu/Prof), not a
     * guarantee every staff mention is caught.
     */
    public static function maskStaffMentions(string $text): string
    {
        $pattern = '/\b(Dosen|Pak|Bu|Prof\.?)\s+([A-Z][a-zA-Z]+(?:\s+[A-Z][a-zA-Z]+){0,2})/u';

        return preg_replace_callback($pattern, function (array $matches) {
            return $matches[1].' '.self::maskReviewerName($matches[2]);
        }, $text);
    }
}
