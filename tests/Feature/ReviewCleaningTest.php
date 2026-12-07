<?php

namespace Tests\Feature;

use App\Exceptions\EmptyRawReviewsException;
use App\Exceptions\SlangDictionaryMissingException;
use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use App\Services\ReviewCleaningService;
use App\Services\ReviewImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewCleaningTest extends TestCase
{
    use RefreshDatabase;

    private function importRealDataset(): void
    {
        app(ReviewImportService::class)->import(base_path('storage/app/sources/ulasan-dinamika-2026-10-28.json'));
    }

    private function importEdgeFixture(): void
    {
        app(ReviewImportService::class)->import(base_path('tests/Fixtures/reviews_edge.json'));
    }

    public function test_positive_cleaning_real_dataset_reports_breakdown(): void
    {
        $this->importRealDataset();

        $stats = app(ReviewCleaningService::class)->clean();

        $this->assertGreaterThan(0, $stats['processed']);
        $this->assertArrayHasKey('removed_reply', $stats);
        $this->assertArrayHasKey('removed_empty', $stats);
        $this->assertArrayHasKey('deduped', $stats);
        $this->assertArrayHasKey('too_short', $stats);
        $this->assertArrayHasKey('ok', $stats);

        $usable = ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])->count();
        $this->assertGreaterThan(400, $usable);
        $this->assertLessThan(650, $usable);
    }

    public function test_positive_owner_reply_removed_during_cleaning(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $replyRaw = ReviewRaw::where('reviewer_name', 'Anwar Sofyan')->first();
        $clean = ReviewClean::where('raw_id', $replyRaw->id)->first();

        $this->assertSame('reply', $clean->quality_flag);
        $this->assertTrue((bool) $clean->is_reply_removed);
    }

    public function test_positive_slang_normalized_during_cleaning(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Slang')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertStringContainsString('bagus banget', $clean->text_clean);
    }

    public function test_negative_empty_raw_reviews_throws(): void
    {
        $this->expectException(EmptyRawReviewsException::class);

        app(ReviewCleaningService::class)->clean();
    }

    public function test_negative_missing_slang_dictionary_throws(): void
    {
        $this->importEdgeFixture();

        $path = resource_path('lang/slang_id.json');
        $backup = $path.'.bak';
        rename($path, $backup);

        try {
            $this->expectException(SlangDictionaryMissingException::class);
            app(ReviewCleaningService::class)->clean();
        } finally {
            rename($backup, $path);
        }
    }

    public function test_edge_terima_kasih_in_original_review_not_removed(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Thanks Not Reply')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertNotSame('reply', $clean->quality_flag);
        $this->assertFalse((bool) $clean->is_reply_removed);
    }

    public function test_edge_campus_name_mention_not_treated_as_reply(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Mentions Campus')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertNotSame('reply', $clean->quality_flag);
    }

    public function test_edge_emoji_only_text_marked_empty_after_clean(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Emoji Only')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertSame('empty_after_clean', $clean->quality_flag);
    }

    public function test_edge_english_text_preserved(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'John Smith')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertNotNull($clean->text_clean);
        $this->assertNotSame('empty_after_clean', $clean->quality_flag);
    }

    public function test_edge_837_char_text_not_truncated_and_newline_becomes_space(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Long Text')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertStringNotContainsString("\n", $clean->text_light);
        $this->assertGreaterThan(700, mb_strlen($clean->text_light));
    }

    public function test_edge_two_identical_texts_one_kept_one_marked_duplicate(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $rawA = ReviewRaw::where('reviewer_name', 'Siti Rahma')->first();
        $rawB = ReviewRaw::where('reviewer_name', 'Budi Santoso')->first();

        $flags = collect([$rawA, $rawB])
            ->map(fn ($r) => ReviewClean::where('raw_id', $r->id)->first()->quality_flag)
            ->sort()
            ->values();

        $this->assertSame(['duplicate', 'too_short'], $flags->all());
    }

    public function test_edge_running_twice_is_idempotent(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();
        $countAfterFirst = ReviewClean::count();

        $secondStats = app(ReviewCleaningService::class)->clean();
        $countAfterSecond = ReviewClean::count();

        $this->assertSame(0, $secondStats['processed']);
        $this->assertSame($countAfterFirst, $countAfterSecond);
    }

    public function test_cli_command_runs_cleaning(): void
    {
        $this->importEdgeFixture();

        $this->artisan('reviews:clean')->assertExitCode(0);

        $this->assertGreaterThan(0, ReviewClean::count());
    }

    public function test_data_quality_endpoint_computes_from_real_data(): void
    {
        $this->importEdgeFixture();
        app(ReviewCleaningService::class)->clean();

        $response = $this->getJson('/data-quality');

        $response->assertOk();
        $response->assertJsonStructure(['total_raw', 'no_text', 'clean_breakdown', 'rating_text_mismatch', 'rating_distribution']);
        $this->assertSame(22, $response->json('total_raw'));
    }

    public function test_edge_high_rating_with_empty_text_flagged_as_mismatch(): void
    {
        $this->importEdgeFixture();

        $stats = app(ReviewCleaningService::class)->clean();

        // "Reviewer Emoji Only": rating 5, text becomes empty after cleaning (emoji/punctuation only)
        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Emoji Only')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertSame('empty_text', $clean->rating_text_signal);
        $this->assertSame(1, $stats['rating_mismatch_empty']);
    }

    public function test_edge_high_rating_with_short_text_flagged_as_mismatch(): void
    {
        $this->importEdgeFixture();

        $stats = app(ReviewCleaningService::class)->clean();

        // "Siti Rahma" and "Budi Santoso": rating 5, text "Bagus" (1 word) — both flagged
        // regardless of one being marked 'duplicate' (rating_text_signal is independent of dedup).
        $siti = ReviewRaw::where('reviewer_name', 'Siti Rahma')->first();
        $budi = ReviewRaw::where('reviewer_name', 'Budi Santoso')->first();

        $this->assertSame('short_text', ReviewClean::where('raw_id', $siti->id)->first()->rating_text_signal);
        $this->assertSame('short_text', ReviewClean::where('raw_id', $budi->id)->first()->rating_text_signal);
        $this->assertSame(2, $stats['rating_mismatch_short']);
    }

    public function test_edge_owner_reply_rows_marked_not_applicable(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        $raw = ReviewRaw::where('reviewer_name', 'Anwar Sofyan')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertSame('not_applicable', $clean->rating_text_signal);
    }

    public function test_edge_high_rating_with_substantial_text_is_consistent(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        // "Reviewer Negative High Rating": rating 5 but long, substantive text — not a mismatch
        // just because the sentiment is critical; mismatch is only about missing/short text.
        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Negative High Rating')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertSame('consistent', $clean->rating_text_signal);
    }

    public function test_edge_low_rating_never_flagged_regardless_of_text_length(): void
    {
        $this->importEdgeFixture();

        app(ReviewCleaningService::class)->clean();

        // "Reviewer One Star Complaint": rating 1 — mismatch signal only applies to high ratings.
        $raw = ReviewRaw::where('reviewer_name', 'Reviewer One Star Complaint')->first();
        $clean = ReviewClean::where('raw_id', $raw->id)->first();

        $this->assertSame('consistent', $clean->rating_text_signal);
    }
}
