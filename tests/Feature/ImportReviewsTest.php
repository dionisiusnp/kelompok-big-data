<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\QualityIssue;
use App\Models\ReviewRaw;
use App\Models\User;
use App\Services\ReviewImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportReviewsTest extends TestCase
{
    use RefreshDatabase;

    private function realDatasetPath(): string
    {
        return base_path('storage/app/sources/ulasan-dinamika-2026-10-28.json');
    }

    private function edgeFixturePath(): string
    {
        return base_path('tests/Fixtures/reviews_edge.json');
    }

    public function test_positive_upload_real_dataset_via_endpoint(): void
    {
        $user = User::factory()->create();
        $file = new UploadedFile($this->realDatasetPath(), 'ulasan-dinamika-2026-10-28.json', 'application/json', null, true);

        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file]);

        $response->assertOk();
        $this->assertDatabaseCount('import_batches', 1);
        $batch = ImportBatch::first();
        $this->assertSame('completed', $batch->status);
        $this->assertSame(976, $batch->total_rows);
        $this->assertSame(976, ReviewRaw::count());
    }

    public function test_positive_cli_import_matches_service_result(): void
    {
        $this->artisan('reviews:import', ['path' => $this->realDatasetPath()])
            ->assertExitCode(0);

        $batch = ImportBatch::first();
        $this->assertSame(976, $batch->total_rows);
        $this->assertSame(976, ReviewRaw::count());
    }

    public function test_negative_corrupt_json_file_rejected(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('corrupt.json', 10, 'application/json');

        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('reviews_raw', 0);
    }

    public function test_negative_missing_reviews_key_rejected(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('no_reviews.json', json_encode(['foo' => 'bar']));

        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('reviews_raw', 0);
    }

    public function test_negative_reviews_key_not_array_rejected(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('reviews_not_array.json', json_encode(['reviews' => 'not-an-array']));

        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('reviews_raw', 0);
    }

    public function test_negative_file_over_5mb_rejected(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('too_big.json', 5121, 'application/json');

        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('import_batches', 0);
    }

    public function test_edge_duplicate_checksum_rejected_original_data_intact(): void
    {
        $user = User::factory()->create();
        $file1 = new UploadedFile($this->edgeFixturePath(), 'reviews_edge.json', 'application/json', null, true);

        $this->actingAs($user)->postJson('/imports', ['file' => $file1])->assertOk();
        $firstCount = ReviewRaw::count();

        $file2 = new UploadedFile($this->edgeFixturePath(), 'reviews_edge.json', 'application/json', null, true);
        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file2]);

        $response->assertStatus(422);
        $this->assertSame($firstCount, ReviewRaw::count());
        $this->assertDatabaseCount('import_batches', 1);
    }

    public function test_edge_empty_reviews_array_completes_with_zero_rows(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('empty_reviews.json', json_encode(['reviews' => []]));

        $response = $this->actingAs($user)->postJson('/imports', ['file' => $file]);

        $response->assertOk();
        $response->assertJsonPath('batch.status', 'completed');
        $response->assertJsonPath('batch.total_rows', 0);
        $this->assertNotNull($response->json('warning'));
    }

    public function test_edge_fixture_rating_null_stored_as_null_without_quality_issue(): void
    {
        app(ReviewImportService::class)->import($this->edgeFixturePath());

        $raw = ReviewRaw::where('reviewer_name', 'Reviewer Null Rating')->first();

        $this->assertNull($raw->rating);
        $this->assertSame(0, QualityIssue::where('raw_id', $raw->id)->count());
    }

    public function test_edge_fixture_rating_out_of_range_flagged_invalid(): void
    {
        app(ReviewImportService::class)->import($this->edgeFixturePath());

        $high = ReviewRaw::where('reviewer_name', 'Reviewer Invalid High')->first();
        $zero = ReviewRaw::where('reviewer_name', 'Reviewer Invalid Zero')->first();

        $this->assertSame(1, QualityIssue::where('raw_id', $high->id)->where('issue_type', 'invalid_rating')->count());
        $this->assertSame(1, QualityIssue::where('raw_id', $zero->id)->where('issue_type', 'invalid_rating')->count());

        // other rows still processed despite invalid rating rows present
        $this->assertSame(22, ReviewRaw::count());
    }

    public function test_edge_fixture_empty_and_whitespace_text_stored_as_null(): void
    {
        app(ReviewImportService::class)->import($this->edgeFixturePath());

        $empty = ReviewRaw::where('reviewer_name', 'Reviewer Empty Text')->first();
        $whitespace = ReviewRaw::where('reviewer_name', 'Reviewer Whitespace Text')->first();

        $this->assertNull($empty->text);
        $this->assertNull($whitespace->text);
    }

    public function test_edge_fixture_emoji_newline_nonlatin_text_preserved_exactly(): void
    {
        app(ReviewImportService::class)->import($this->edgeFixturePath());

        $emoji = ReviewRaw::where('reviewer_name', 'Reviewer Emoji Only')->first();
        $this->assertSame('😀👍❤️!!!', $emoji->text);

        $long = ReviewRaw::where('reviewer_name', 'Reviewer Long Text')->first();
        $this->assertSame(837, mb_strlen($long->text));
        $this->assertSame(2, substr_count($long->text, "\n"));
    }

    public function test_edge_failure_mid_import_rolls_back_completely(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bad').'.json';
        file_put_contents($tmp, json_encode(['reviews' => [
            ['index' => 1, 'name' => 'A', 'rating' => 5, 'text' => 'ok row before failure'],
            ['index' => 2, 'name' => 'B', 'rating' => 99, 'text' => 'row that needs quality_issues insert'],
        ]]));

        // drop quality_issues mid-run so the second row's invalid-rating insert throws,
        // forcing the whole transaction (including the first, valid row) to roll back
        \Illuminate\Support\Facades\Schema::drop('quality_issues');

        try {
            app(ReviewImportService::class)->import($tmp);
            $this->fail('Expected exception was not thrown.');
        } catch (\Throwable $e) {
            // expected: quality_issues table missing simulates a mid-transaction failure
        }

        $this->assertDatabaseCount('import_batches', 0);
        $this->assertDatabaseCount('reviews_raw', 0);

        @unlink($tmp);
    }

    public function test_positive_date_fields_parsed_from_new_crawl_format(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dated').'.json';
        file_put_contents($tmp, json_encode(['reviews' => [
            [
                'index' => 1, 'name' => 'A', 'rating' => 5, 'text' => 'Bagus sekali',
                'reviewId' => 'abc123', 'date' => '9 bulan lalu',
                'durationValue' => 9, 'durationUnit' => 'month', 'estimatedDate' => '2026-03-14',
            ],
        ]]));

        app(ReviewImportService::class)->import($tmp);

        $raw = ReviewRaw::first();
        $this->assertSame('abc123', $raw->review_id);
        $this->assertSame('9 bulan lalu', $raw->date_text);
        $this->assertSame(9, $raw->duration_value);
        $this->assertSame('month', $raw->duration_unit);
        $this->assertSame('2026-03-14', $raw->estimated_date->toDateString());

        @unlink($tmp);
    }

    public function test_negative_old_format_without_date_fields_still_imports_cleanly(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nodate').'.json';
        file_put_contents($tmp, json_encode(['reviews' => [
            ['index' => 1, 'name' => 'A', 'rating' => 5, 'text' => 'Bagus'],
        ]]));

        app(ReviewImportService::class)->import($tmp);

        $raw = ReviewRaw::first();
        $this->assertNull($raw->review_id);
        $this->assertNull($raw->date_text);
        $this->assertNull($raw->duration_value);
        $this->assertNull($raw->duration_unit);
        $this->assertNull($raw->estimated_date);

        @unlink($tmp);
    }

    public function test_edge_invalid_duration_unit_and_malformed_date_stored_as_null(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'baddate').'.json';
        file_put_contents($tmp, json_encode(['reviews' => [
            [
                'index' => 1, 'name' => 'A', 'rating' => 5, 'text' => 'Oke',
                'durationUnit' => 'decade', 'estimatedDate' => 'not-a-date',
            ],
        ]]));

        app(ReviewImportService::class)->import($tmp);

        $raw = ReviewRaw::first();
        $this->assertNull($raw->duration_unit);
        $this->assertNull($raw->estimated_date);

        @unlink($tmp);
    }
}
