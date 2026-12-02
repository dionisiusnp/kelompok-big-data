<?php

namespace App\Support;

use App\Exceptions\SlangDictionaryMissingException;

class SlangDictionary
{
    public static function load(?string $path = null): array
    {
        $path ??= resource_path('lang/slang_id.json');

        if (! is_file($path) || ! is_readable($path)) {
            throw new SlangDictionaryMissingException("Kamus slang tidak ditemukan di: {$path}");
        }

        $contents = file_get_contents($path);
        $map = json_decode($contents, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($map)) {
            throw new SlangDictionaryMissingException("Kamus slang tidak valid: {$path}");
        }

        return $map;
    }
}
