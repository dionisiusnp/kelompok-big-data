<?php

namespace Tests\Feature;

use App\Models\DatasetVersion;
use App\Models\Topic;
use App\Models\TopicRating;
use App\Models\TopicRun;
use App\Models\User;
use App\Services\TopicEvaluationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopicEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private function makeRun(string $algorithm, array $metrics, int $datasetVersionId, bool $isActive = true): TopicRun
    {
        return TopicRun::create([
            'algorithm' => $algorithm,
            'params' => [],
            'seed' => 42,
            'dataset_version_id' => $datasetVersionId,
            'metrics' => $metrics,
            'status' => 'completed',
            'is_active' => $isActive,
        ]);
    }

    private function makeTopic(TopicRun $run, int $topicNo = 0): Topic
    {
        return Topic::create([
            'run_id' => $run->id,
            'topic_no' => $topicNo,
            'keywords' => ['bagus', 'dosen'],
            'share_pct' => 50.0,
        ]);
    }

    public function test_positive_two_active_runs_produce_comparison_with_winners(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);

        $lda = $this->makeRun('lda', ['coherence_cv' => 0.30, 'topic_diversity' => 0.6, 'outlier_ratio' => null], $dataset->id);
        $bertopic = $this->makeRun('bertopic', ['coherence_cv' => 0.50, 'topic_diversity' => 0.8, 'outlier_ratio' => 0.25], $dataset->id);

        $response = $this->getJson('/evaluation');

        $response->assertOk();
        $response->assertJsonPath('empty', false);
        $response->assertJsonPath('comparison.coherence_cv.winner', 'bertopic');
        $response->assertJsonPath('comparison.outlier_ratio.lda', null);
        $response->assertJsonPath('comparison.outlier_ratio.bertopic', 0.25);
        $response->assertJsonPath('comparison.dataset_version_mismatch', false);
    }

    public function test_positive_two_raters_average_computed(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $run = $this->makeRun('lda', ['coherence_cv' => 0.3], $dataset->id);
        $topic = $this->makeTopic($run);

        TopicRating::create(['topic_id' => $topic->id, 'rater' => 'Alice', 'score' => 4]);
        TopicRating::create(['topic_id' => $topic->id, 'rater' => 'Bob', 'score' => 5]);

        $result = app(TopicEvaluationService::class)->topicInterpretability($topic->fresh());

        $this->assertSame('ok', $result['status']);
        $this->assertSame(4.5, $result['average']);
    }

    public function test_negative_one_algorithm_not_run_yet_shows_empty_state(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $this->makeRun('lda', ['coherence_cv' => 0.3], $dataset->id);
        // no bertopic run at all

        $response = $this->getJson('/evaluation');

        $response->assertOk();
        $response->assertJsonPath('empty', true);
        $response->assertJsonPath('missing.bertopic', true);
        $response->assertJsonPath('missing.lda', false);
    }

    public function test_negative_runs_from_different_dataset_versions_flag_warning(): void
    {
        $datasetA = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $datasetB = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 520, 'n_lda_docs' => 520, 'n_bertopic_docs' => 520]);

        $this->makeRun('lda', ['coherence_cv' => 0.3], $datasetA->id);
        $this->makeRun('bertopic', ['coherence_cv' => 0.5], $datasetB->id);

        $response = $this->getJson('/evaluation');

        $response->assertOk();
        $response->assertJsonPath('comparison.dataset_version_mismatch', true);
    }

    public function test_negative_score_out_of_range_rejected(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $run = $this->makeRun('lda', ['coherence_cv' => 0.3], $dataset->id);
        $topic = $this->makeTopic($run);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson("/topics/{$topic->id}/ratings", [
            'rater' => 'Alice', 'score' => 6,
        ]);

        $response->assertStatus(422);
    }

    public function test_edge_uncomputable_coherence_shows_na_with_reason(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $this->makeRun('lda', ['coherence_cv' => null], $dataset->id);
        $this->makeRun('bertopic', ['coherence_cv' => 0.5], $dataset->id);

        $response = $this->getJson('/evaluation');

        $response->assertJsonPath('comparison.coherence_cv.winner', 'n/a');
        $this->assertNotNull($response->json('comparison.coherence_cv.reason'));
    }

    public function test_edge_tied_values_within_threshold_shows_seri_without_forced_winner(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $this->makeRun('lda', ['coherence_cv' => 0.450], $dataset->id);
        $this->makeRun('bertopic', ['coherence_cv' => 0.455], $dataset->id);

        $response = $this->getJson('/evaluation');

        $response->assertJsonPath('comparison.coherence_cv.winner', 'seri');
    }

    public function test_edge_single_rater_marked_insufficient(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $run = $this->makeRun('lda', ['coherence_cv' => 0.3], $dataset->id);
        $topic = $this->makeTopic($run);

        TopicRating::create(['topic_id' => $topic->id, 'rater' => 'Alice', 'score' => 4]);

        $result = app(TopicEvaluationService::class)->topicInterpretability($topic->fresh());

        $this->assertSame('insufficient', $result['status']);
        $this->assertNull($result['average']);
    }

    public function test_edge_bertopic_losing_every_metric_still_displayed_as_is(): void
    {
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 500, 'n_lda_docs' => 500, 'n_bertopic_docs' => 500]);
        $this->makeRun('lda', ['coherence_cv' => 0.6, 'topic_diversity' => 0.9], $dataset->id);
        $this->makeRun('bertopic', ['coherence_cv' => 0.2, 'topic_diversity' => 0.3, 'outlier_ratio' => 0.7], $dataset->id);

        $response = $this->getJson('/evaluation');

        $response->assertOk();
        $response->assertJsonPath('comparison.coherence_cv.winner', 'lda');
        $response->assertJsonPath('comparison.topic_diversity.winner', 'lda');
        $response->assertJsonPath('comparison.coherence_cv.bertopic', 0.2);
    }
}
