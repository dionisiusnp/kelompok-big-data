<?php

namespace App\Support;

class OwnerReplyDetector
{
    private const REPLY_PREFIX = 'hi kak,';

    private const REPLY_MARKER = 'universitas dinamika (stikom surabaya)';

    public static function isReply(string $text): bool
    {
        $normalized = mb_strtolower(trim($text));

        return str_starts_with($normalized, self::REPLY_PREFIX)
            && str_contains($normalized, self::REPLY_MARKER);
    }
}
