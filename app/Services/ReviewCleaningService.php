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

    /**
     * Rating dianggap "tinggi" mulai dari nilai ini untuk deteksi mismatch
     * rating-vs-teks (rating tinggi tapi teks kosong/sangat pendek — tanda
     * reviewer kasih bintang tanpa feedback yang nyambung).
     */
    private const HIGH_RATING_THRESHOLD = 4;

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
            'rating_mismatch_empty' => 0,
            'rating_mismatch_short' => 0,
        ];

        $seenTextClean = [];

        DB::transaction(function () use ($pending, $slangMap, &$stats, &$seenTextClean) {
            foreach ($pending as $raw) {
                $stats['processed']++;

                if (OwnerReplyDetector::isReply($raw->text)) {
                    ReviewClean::create([
                        'raw_id' => $raw->id,
                        'estimated_date' => $raw->estimated_date,
                        'text_clean' => null,
                        'text_light' => null,
                        'rating' => $raw->rating,
                        'is_reply_removed' => true,
                        'quality_flag' => 'reply',
                        'rating_text_signal' => 'not_applicable',
                    ]);
                    $stats['removed_reply']++;

                    continue;
                }

                $textLight = TextNormalizer::lightNormalize($raw->text);
                $textClean = TextNormalizer::cleanNormalize($raw->text, $slangMap);

                if ($textClean === '') {
                    $signal = $this->ratingTextSignal($raw->rating, null);

                    ReviewClean::create([
                        'raw_id' => $raw->id,
                        'estimated_date' => $raw->estimated_date,
                        'text_clean' => null,
                        'text_light' => $textLight !== '' ? $textLight : null,
                        'rating' => $raw->rating,
                        'is_reply_removed' => false,
                        'quality_flag' => 'empty_after_clean',
                        'rating_text_signal' => $signal,
                    ]);
                    $stats['removed_empty']++;
                    $this->incrementMismatchStat($stats, $signal);

                    continue;
                }

                if (isset($seenTextClean[$textClean])) {
                    $signal = $this->ratingTextSignal($raw->rating, $textClean);

                    ReviewClean::create([
                        'raw_id' => $raw->id,
                        'estimated_date' => $raw->estimated_date,
                        'text_clean' => $textClean,
                        'text_light' => $textLight,
                        'rating' => $raw->rating,
                        'is_reply_removed' => false,
                        'quality_flag' => 'duplicate',
                        'rating_text_signal' => $signal,
                    ]);
                    $stats['deduped']++;
                    $this->incrementMismatchStat($stats, $signal);

                    continue;
                }

                $seenTextClean[$textClean] = true;

                $wordCount = count(preg_split('/\s+/u', $textClean, -1, PREG_SPLIT_NO_EMPTY));
                $flag = $wordCount <= self::TOO_SHORT_WORD_COUNT ? 'too_short' : 'ok';
                $signal = $this->ratingTextSignal($raw->rating, $textClean);

                ReviewClean::create([
                    'raw_id' => $raw->id,
                        'estimated_date' => $raw->estimated_date,
                    'text_clean' => $textClean,
                    'text_light' => $textLight,
                    'rating' => $raw->rating,
                    'is_reply_removed' => false,
                    'quality_flag' => $flag,
                    'rating_text_signal' => $signal,
                ]);

                $stats[$flag === 'too_short' ? 'too_short' : 'ok']++;
                $this->incrementMismatchStat($stats, $signal);
            }
        });

        return $stats;
    }

    public function ratingTextSignal(?int $rating, ?string $textClean): string
    {
        if ($rating === null || $rating < self::HIGH_RATING_THRESHOLD) {
            return 'consistent';
        }

        if ($textClean === null || $textClean === '') {
            return 'empty_text';
        }

        $wordCount = count(preg_split('/\s+/u', $textClean, -1, PREG_SPLIT_NO_EMPTY));

        return $wordCount <= self::TOO_SHORT_WORD_COUNT ? 'short_text' : 'consistent';
    }

    private function incrementMismatchStat(array &$stats, string $signal): void
    {
        if ($signal === 'empty_text') {
            $stats['rating_mismatch_empty']++;
        } elseif ($signal === 'short_text') {
            $stats['rating_mismatch_short']++;
        }
    }
}
