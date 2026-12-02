<?php

namespace App\Services;

use App\Exceptions\EmptyRawReviewsException;
use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use App\Support\OwnerReplyDetector;
use App\Support\SlangDictionary;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;

class ReviewCleaningService
{
    private const TOO_SHORT_WORD_COUNT = 2;

    public function clean(): array
    {
        if (ReviewRaw::count() === 0) {
            throw new EmptyRawReviewsException('reviews_raw kosong. Jalankan import terlebih dahulu.');
        }

        $slangMap = SlangDictionary::load();

        $pending = ReviewRaw::whereNotNull('text')
            ->whereDoesntHave('clean')
            ->get();

        $stats = [
            'processed' => 0,
            'removed_reply' => 0,
            'removed_empty' => 0,
            'deduped' => 0,
            'too_short' => 0,
            'ok' => 0,
        ];

        $seenTextClean = [];

        DB::transaction(function () use ($pending, $slangMap, &$stats, &$seenTextClean) {
            foreach ($pending as $raw) {
                $stats['processed']++;

                if (OwnerReplyDetector::isReply($raw->text)) {
                    ReviewClean::create([
                        'raw_id' => $raw->id,
                        'text_clean' => null,
                        'text_light' => null,
                        'rating' => $raw->rating,
                        'is_reply_removed' => true,
                        'quality_flag' => 'reply',
                    ]);
                    $stats['removed_reply']++;

                    continue;
                }

                $textLight = TextNormalizer::lightNormalize($raw->text);
                $textClean = TextNormalizer::cleanNormalize($raw->text, $slangMap);

                if ($textClean === '') {
                    ReviewClean::create([
                        'raw_id' => $raw->id,
                        'text_clean' => null,
                        'text_light' => $textLight !== '' ? $textLight : null,
                        'rating' => $raw->rating,
                        'is_reply_removed' => false,
                        'quality_flag' => 'empty_after_clean',
                    ]);
                    $stats['removed_empty']++;

                    continue;
                }

                if (isset($seenTextClean[$textClean])) {
                    ReviewClean::create([
                        'raw_id' => $raw->id,
                        'text_clean' => $textClean,
                        'text_light' => $textLight,
                        'rating' => $raw->rating,
                        'is_reply_removed' => false,
                        'quality_flag' => 'duplicate',
                    ]);
                    $stats['deduped']++;

                    continue;
                }

                $seenTextClean[$textClean] = true;

                $wordCount = count(preg_split('/\s+/u', $textClean, -1, PREG_SPLIT_NO_EMPTY));
                $flag = $wordCount <= self::TOO_SHORT_WORD_COUNT ? 'too_short' : 'ok';

                ReviewClean::create([
                    'raw_id' => $raw->id,
                    'text_clean' => $textClean,
                    'text_light' => $textLight,
                    'rating' => $raw->rating,
                    'is_reply_removed' => false,
                    'quality_flag' => $flag,
                ]);

                $stats[$flag === 'too_short' ? 'too_short' : 'ok']++;
            }
        });

        return $stats;
    }
}
