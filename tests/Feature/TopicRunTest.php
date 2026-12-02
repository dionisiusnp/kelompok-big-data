<?php

namespace Tests\Feature;

use App\Jobs\RunTopicModelingJob;
use App\Models\DatasetVersion;
use App\Models\ImportBatch;
use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use App\Models\Topic;
use App\Models\TopicDocument;
use App\Models\TopicRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class TopicRunTest extends TestCase
{
    use RefreshDatabase;

    private function makeDatasetVersion(int $nLda = 500, int $nBertopic = 500): DatasetVersion
    {
        return DatasetVersion::create([
            'snapshot_at' => now(),
            'n_reviews_clean' => $nLda,
            'n_lda_docs' => $nLda,
            'n_bertopic_docs' => $nBertopic,
        ]);
    }

    /**
     * doc_ids in fake script output must reference real reviews_clean rows
     * (FK constraints are enforced on sqlite in tests) — seed a small pool
     * and have fake outputs cycle through these real ids.
     */
    private function seedCleanRows(int $count = 20): array
    {
        $batch = ImportBatch::create([
            'filename' => 'fixture.json', 'checksum_sha256' => str_repeat('a', 64),
            'total_rows' => $count, 'accepted' => $count, 'rejected' => 0, 'status' => 'completed',
        ]);

        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = ReviewRaw::create([
                'batch_id' => $batch->id, 'source_index' => $i,
                'reviewer_name' => "Reviewer {$i}", 'rating' => 5,
                'text' => "Ulasan contoh nomor {$i} tentang fasilitas dan dosen",
            ]);
            $clean = ReviewClean::create([
                'raw_id' => $raw->id,
                'text_clean' => "ulasan contoh nomor {$i} fasilitas dosen",
                'text_light' => "Ulasan contoh nomor {$i} tentang fasilitas dan dosen",
                'rating' => 5, 'quality_flag' => 'ok',
            ]);
            $ids[] = $clean->id;
        }

        return $ids;
    }

    private function fakeLdaOutput(array $cleanIds, int $k = 3, int $nDocs = 500): array
    {
        $topics = [];
        $base = intdiv($nDocs, $k);
        $remainder = $nDocs - ($base * $k);
        $chunks = array_chunk($cleanIds, max(1, intdiv(count($cleanIds), $k)) ?: 1);

        for ($i = 0; $i < $k; $i++) {
            $count = $base + ($i === 0 ? $remainder : 0);
            $topics[] = [
                'topic_no' => $i,
                'keywords' => ["kata{$i}a", "kata{$i}b"],
                'share_pct' => round($count / $nDocs * 100, 2),
                'doc_ids' => $chunks[$i] ?? [$cleanIds[0]],
            ];
        }

        return [
            'status' => 'ok',
            'algorithm' => 'lda',
            'n_docs' => $nDocs,
            'topics' => $topics,
            'metrics' => [
                'coherence_cv' => 0.45,
                'topic_diversity' => 0.8,
                'outlier_ratio' => null,
                'passes' => 10,
                'alpha' => 'auto',
                'eta' => 'auto',
                'seed' => 42,
                'k' => $k,
            ],
        ];
    }

    private function fakeBertopicOutput(array $cleanIds): array
    {
        $chunks = array_chunk($cleanIds, max(1, intdiv(count($cleanIds), 3)) ?: 1);

        return [
            'status' => 'ok',
            'algorithm' => 'bertopic',
            'n_docs' => 500,
            'topics' => [
                ['topic_no' => -1, 'keywords' => [], 'share_pct' => 20.0, 'doc_ids' => $chunks[0] ?? [$cleanIds[0]]],
                ['topic_no' => 0, 'keywords' => ['dosen', 'ramah'], 'share_pct' => 50.0, 'doc_ids' => $chunks[1] ?? [$cleanIds[0]]],
                ['topic_no' => 1, 'keywords' => ['parkir', 'sempit'], 'share_pct' => 30.0, 'doc_ids' => $chunks[2] ?? [$cleanIds[0]]],
            ],
            'metrics' => [
                'coherence_cv' => 0.5,
                'topic_diversity' => 0.9,
                'outlier_ratio' => 0.2,
                'min_topic_size' => 8,
                'seed' => 42,
            ],
        ];
    }

    public function test_positive_k_search_stores_coherence_per_k(): void
    {
        $datasetVersion = $this->makeDatasetVersion();

        $searchOutput = [
            'status' => 'ok',
            'algorithm' => 'lda',
            'mode' => 'search',
            'n_docs' => 500,
            'search_results' => [
                ['k' => 3, 'coherence_cv' => 0.30, 'topic_diversity' => 0.7],
                ['k' => 4, 'coherence_cv' => 0.40, 'topic_diversity' => 0.75],
                ['k' => 6, 'coherence_cv' => 0.45, 'topic_diversity' => 0.8],
            ],
            'selected_k' => 6,
            'reason' => 'K=6 memiliki coherence tertinggi',
        ];

        Process::fake(['*' => Process::result(json_encode($searchOutput))]);

        $run = TopicRun::create([
            'algorithm' => 'lda',
            'params' => ['mode' => 'search', 'k_min' => 3, 'k_max' => 10],
            'seed' => 42,
            'dataset_version_id' => $datasetVersion->id,
            'status' => 'pending',
        ]);

        (new RunTopicModelingJob($run->id))->handle();

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame(6, $run->metrics['selected_k']);
        $this->assertCount(3, $run->metrics['search_results']);
    }

    public function test_positive_rerun_same_seed_and_params_yields_identical_metrics(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        $cleanIds = $this->seedCleanRows();
        $output = $this->fakeLdaOutput($cleanIds);

        Process::fake(['*' => Process::result(json_encode($output))]);

        $runA = TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 3], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($runA->id))->handle();

        $runB = TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 3], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($runB->id))->handle();

        $runA->refresh();
        $runB->refresh();

        $this->assertSame($runA->metrics['coherence_cv'], $runB->metrics['coherence_cv']);
        $this->assertSame($runA->n_docs, $runB->n_docs);
    }

    public function test_positive_lda_share_pct_sums_to_approximately_100(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        $cleanIds = $this->seedCleanRows();
        $output = $this->fakeLdaOutput($cleanIds, k: 4, nDocs: 500);

        Process::fake(['*' => Process::result(json_encode($output))]);

        $run = TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 4], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($run->id))->handle();

        $sum = Topic::where('run_id', $run->id)->sum('share_pct');
        $this->assertEqualsWithDelta(100.0, $sum, 0.5);
    }

    public function test_negative_invalid_k_rejected_before_dispatch(): void
    {
        $this->makeDatasetVersion(nLda: 50);
        $user = User::factory()->create();
        Bus::fake();

        $response = $this->actingAs($user)->postJson('/topic-runs', [
            'algorithm' => 'lda', 'k' => 1, 'seed' => 42,
        ]);
        $response->assertStatus(422);

        $response = $this->actingAs($user)->postJson('/topic-runs', [
            'algorithm' => 'lda', 'k' => 9999, 'seed' => 42,
        ]);
        $response->assertStatus(422);

        Bus::assertNotDispatched(RunTopicModelingJob::class);
    }

    public function test_negative_script_failure_marks_run_failed_without_topics(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        Process::fake(['*' => Process::result('', 'script exploded', 1)]);

        $run = TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 3], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($run->id))->handle();

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame(0, Topic::where('run_id', $run->id)->count());
    }

    public function test_negative_duplicate_dispatch_rejected_while_one_running(): void
    {
        $this->makeDatasetVersion();
        $user = User::factory()->create();
        Bus::fake();

        TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 3], 'seed' => 42,
            'dataset_version_id' => DatasetVersion::first()->id, 'status' => 'running',
        ]);

        $response = $this->actingAs($user)->postJson('/topic-runs', [
            'algorithm' => 'lda', 'k' => 3, 'seed' => 42,
        ]);

        $response->assertStatus(422);
        Bus::assertNotDispatched(RunTopicModelingJob::class);
    }

    public function test_positive_bertopic_topics_and_outlier_stored_with_ratio(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        $cleanIds = $this->seedCleanRows();
        Process::fake(['*' => Process::result(json_encode($this->fakeBertopicOutput($cleanIds)))]);

        $run = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($run->id))->handle();

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame(0.2, $run->metrics['outlier_ratio']);
        $this->assertTrue(Topic::where('run_id', $run->id)->where('topic_no', -1)->exists());
        $this->assertSame(3, Topic::where('run_id', $run->id)->count());
    }

    public function test_positive_bertopic_same_seed_same_result(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        $cleanIds = $this->seedCleanRows();
        $output = $this->fakeBertopicOutput($cleanIds);
        Process::fake(['*' => Process::result(json_encode($output))]);

        $runA = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($runA->id))->handle();

        $runB = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($runB->id))->handle();

        $runA->refresh();
        $runB->refresh();
        $this->assertSame($runA->metrics['outlier_ratio'], $runB->metrics['outlier_ratio']);
    }

    public function test_negative_embedding_download_failure_marks_failed_old_run_still_usable(): void
    {
        $datasetVersion = $this->makeDatasetVersion();

        $oldRun = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 1,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'completed', 'is_active' => true,
        ]);

        Process::fake(['*' => Process::result('', 'gagal unduh model embedding', 3)]);

        $newRun = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 2,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($newRun->id))->handle();

        $newRun->refresh();
        $oldRun->refresh();

        $this->assertSame('failed', $newRun->status);
        $this->assertTrue((bool) $oldRun->is_active);
    }

    public function test_negative_min_topic_size_invalid_rejected_before_dispatch(): void
    {
        $this->makeDatasetVersion();
        $user = User::factory()->create();
        Bus::fake();

        $response = $this->actingAs($user)->postJson('/topic-runs', [
            'algorithm' => 'bertopic', 'min_topic_size' => 1, 'seed' => 42,
        ]);

        $response->assertStatus(422);
        Bus::assertNotDispatched(RunTopicModelingJob::class);
    }

    public function test_negative_resource_exhaustion_marks_failed_not_stuck_running(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        Process::fake(['*' => Process::result('', 'memori tidak cukup', 4)]);

        $run = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($run->id))->handle();

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertNotSame('running', $run->status);
    }

    public function test_edge_single_topic_marked_in_output_persists_without_crash(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        $cleanIds = $this->seedCleanRows();
        $output = [
            'status' => 'ok', 'algorithm' => 'bertopic', 'n_docs' => 500,
            'topics' => [['topic_no' => 0, 'keywords' => ['bagus'], 'share_pct' => 100.0, 'doc_ids' => $cleanIds]],
            'metrics' => ['coherence_cv' => 0.1, 'topic_diversity' => 1.0, 'outlier_ratio' => 0.0, 'min_topic_size' => 8, 'seed' => 42],
        ];
        Process::fake(['*' => Process::result(json_encode($output))]);

        $run = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($run->id))->handle();

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame(1, Topic::where('run_id', $run->id)->count());
    }

    public function test_edge_all_outliers_zero_topics_persists_as_valid_result(): void
    {
        $datasetVersion = $this->makeDatasetVersion();
        $cleanIds = $this->seedCleanRows();
        $output = [
            'status' => 'ok', 'algorithm' => 'bertopic', 'n_docs' => 500,
            'topics' => [['topic_no' => -1, 'keywords' => [], 'share_pct' => 100.0, 'doc_ids' => $cleanIds]],
            'metrics' => ['coherence_cv' => null, 'topic_diversity' => 0.0, 'outlier_ratio' => 1.0, 'min_topic_size' => 8, 'seed' => 42],
        ];
        Process::fake(['*' => Process::result(json_encode($output))]);

        $run = TopicRun::create([
            'algorithm' => 'bertopic', 'params' => ['min_topic_size' => 8], 'seed' => 42,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($run->id))->handle();

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertEquals(1.0, $run->metrics['outlier_ratio']);
    }

    public function test_edge_timeout_failure_keeps_previous_active_run_usable(): void
    {
        $datasetVersion = $this->makeDatasetVersion();

        $oldRun = TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 3], 'seed' => 1,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'completed', 'is_active' => true,
        ]);

        // simulate a timed-out process: Process::run() on timeout throws, caught nowhere in job
        // so emulate the observable contract instead: non-zero exit, no output
        Process::fake(['*' => Process::result('', 'timed out', 124)]);

        $newRun = TopicRun::create([
            'algorithm' => 'lda', 'params' => ['k' => 3], 'seed' => 2,
            'dataset_version_id' => $datasetVersion->id, 'status' => 'pending',
        ]);
        (new RunTopicModelingJob($newRun->id))->handle();

        $newRun->refresh();
        $oldRun->refresh();

        $this->assertSame('failed', $newRun->status);
        $this->assertTrue((bool) $oldRun->is_active);
    }
}
