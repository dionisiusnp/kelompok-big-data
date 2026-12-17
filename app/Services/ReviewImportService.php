<?php

namespace App\Services;

use App\Exceptions\DuplicateImportException;
use App\Exceptions\InvalidImportFileException;
use App\Models\ImportBatch;
use App\Models\QualityIssue;
use App\Models\ReviewRaw;
use Illuminate\Support\Facades\DB;

class ReviewImportService
{
    public function import(string $path): ImportBatch
    {
        $checksum = hash_file('sha256', $path);

        if (ImportBatch::where('checksum_sha256', $checksum)->exists()) {
            throw new DuplicateImportException($checksum);
        }

        $contents = file_get_contents($path);
        $data = json_decode($contents, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            ImportBatch::create([
                'filename' => basename($path),
                'checksum_sha256' => $checksum,
                'status' => 'failed',
            ]);

            throw new InvalidImportFileException('File bukan JSON yang valid.');
        }

        if (! isset($data['reviews']) || ! is_array($data['reviews'])) {
            ImportBatch::create([
                'filename' => basename($path),
                'checksum_sha256' => $checksum,
                'status' => 'failed',
            ]);

            throw new InvalidImportFileException("Key 'reviews' tidak ditemukan atau bukan array.");
        }

        $reviews = $data['reviews'];

        return DB::transaction(function () use ($reviews, $path, $checksum) {
            $batch = ImportBatch::create([
                'filename' => basename($path),
                'checksum_sha256' => $checksum,
                'total_rows' => count($reviews),
                'accepted' => 0,
                'rejected' => 0,
                'status' => 'pending',
            ]);

            $accepted = 0;
            $rejected = 0;

            foreach ($reviews as $position => $row) {
                $sourceIndex = $row['index'] ?? $position;
                $reviewerName = $row['name'] ?? null;
                $avatarUrl = $row['avatar'] ?? null;

                $text = $row['text'] ?? null;
                if (is_string($text) && trim($text) === '') {
                    $text = null;
                }

                [$ratingToStore, $isInvalidRating] = $this->resolveRating($row['rating'] ?? null);

                $raw = ReviewRaw::create([
                    'batch_id' => $batch->id,
                    'source_index' => $sourceIndex,
                    'reviewer_name' => $reviewerName,
                    'rating' => $ratingToStore,
                    'text' => $text,
                    'avatar_url' => $avatarUrl,
                    'review_id' => $row['reviewId'] ?? null,
                    'date_text' => $row['date'] ?? null,
                    'duration_value' => is_numeric($row['durationValue'] ?? null) ? (int) $row['durationValue'] : null,
                    'duration_unit' => $this->resolveDurationUnit($row['durationUnit'] ?? null),
                    'estimated_date' => $this->resolveEstimatedDate($row['estimatedDate'] ?? null),
                ]);

                if ($isInvalidRating) {
                    QualityIssue::create([
                        'raw_id' => $raw->id,
                        'issue_type' => 'invalid_rating',
                        'detail' => 'Nilai rating asli: '.json_encode($row['rating'] ?? null),
                    ]);
                    $rejected++;
                } else {
                    $accepted++;
                }
            }

            $batch->update([
                'accepted' => $accepted,
                'rejected' => $rejected,
                'status' => 'completed',
            ]);

            return $batch;
        });
    }

    /**
     * @return array{0: int|null, 1: bool} [rating to persist, is invalid]
     */
    private function resolveRating(mixed $rating): array
    {
        if ($rating === null) {
            return [null, false];
        }

        if (! is_numeric($rating) || (int) $rating != $rating || (int) $rating < 1 || (int) $rating > 5) {
            return [is_numeric($rating) ? (int) $rating : null, true];
        }

        return [(int) $rating, false];
    }

    private function resolveDurationUnit(mixed $unit): ?string
    {
        return in_array($unit, ['day', 'week', 'month', 'year'], true) ? $unit : null;
    }

    private function resolveEstimatedDate(mixed $date): ?string
    {
        if (! is_string($date) || $date === '') {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
