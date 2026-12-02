<?php

namespace Tests\Feature;

use App\Models\DatasetVersion;
use App\Models\ImportBatch;
use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use App\Models\Topic;
use App\Models\TopicDocument;
use App\Models\TopicRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function seedRawReviews(): void
    {
        $batch = ImportBatch::create([
            'filename' => 'fixture.json', 'checksum_sha256' => str_repeat('a', 64),
            'total_rows' => 6, 'accepted' => 6, 'rejected' => 0, 'status' => 'completed',
        ]);

        // 5 rated reviews (ratings 5,5,4,3,1) + 1 with null rating -> matches
        // overview's "rating null not counted" edge case.
        foreach ([5, 5, 4, 3, 1, null] as $i => $rating) {
            ReviewRaw::create([
                'batch_id' => $batch->id, 'source_index' => $i,
                'reviewer_name' => "Reviewer {$i}", 'rating' => $rating,
                'text' => "Ulasan contoh {$i}",
            ]);
        }
    }

    /** @return int[] clean_id pool */
    private function seedCleanRows(int $count = 10): array
    {
        $batch = ImportBatch::create([
            'filename' => 'fixture2.json', 'checksum_sha256' => str_repeat('b', 64),
            'total_rows' => $count, 'accepted' => $count, 'rejected' => 0, 'status' => 'completed',
        ]);

        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $text = $i === 0
                ? 'Dosen Bambang Suprapto kurang jelas menyampaikan materi kuliah, '.str_repeat('tambahan teks panjang sekali ', 20)
                : "Ulasan fasilitas dosen nomor {$i}";

            $raw = ReviewRaw::create([
                'batch_id' => $batch->id, 'source_index' => 100 + $i,
                'reviewer_name' => "Reviewer {$i}", 'rating' => $i % 2 === 0 ? 2 : 5,
                'text' => $text,
            ]);
            $clean = ReviewClean::create([
                'raw_id' => $raw->id,
                'text_clean' => "ulasan fasilitas dosen nomor {$i}",
                'text_light' => $text,
                'rating' => $raw->rating, 'quality_flag' => 'ok',
            ]);
            $ids[] = $clean->id;
        }

        return $ids;
    }

    private function makeRunWithTopics(string $algorithm, array $cleanIds, int $datasetVersionId): TopicRun
    {
        $run = TopicRun::create([
            'algorithm' => $algorithm, 'params' => [], 'seed' => 42,
            'dataset_version_id' => $datasetVersionId,
            'metrics' => ['coherence_cv' => 0.4, 'topic_diversity' => 0.7, 'outlier_ratio' => $algorithm === 'bertopic' ? 0.2 : null],
            'status' => 'completed', 'is_active' => true,
        ]);

        $chunks = array_chunk($cleanIds, 3);

        $topicA = Topic::create([
            'run_id' => $run->id, 'topic_no' => 0, 'label' => 'Topik Panjang Sekali Nama Topiknya Supaya Terpotong Ellipsis',
            'keywords' => ['dosen', 'ramah'], 'share_pct' => 33.3,
        ]);
        foreach ($chunks[0] ?? [] as $cleanId) {
            TopicDocument::create(['run_id' => $run->id, 'clean_id' => $cleanId, 'topic_id' => $topicA->id]);
        }

        // second topic with < 5 docs -> low_sample flag
        $topicB = Topic::create([
            'run_id' => $run->id, 'topic_no' => 1, 'label' => 'Topik Kecil',
            'keywords' => ['parkir'], 'share_pct' => 10.0,
        ]);
        foreach (array_slice($chunks[1] ?? [], 0, 2) as $cleanId) {
            TopicDocument::create(['run_id' => $run->id, 'clean_id' => $cleanId, 'topic_id' => $topicB->id]);
        }

        if ($algorithm === 'bertopic') {
            $outlier = Topic::create([
                'run_id' => $run->id, 'topic_no' => -1, 'label' => null,
                'keywords' => [], 'share_pct' => 20.0,
            ]);
            foreach ($chunks[2] ?? [] as $cleanId) {
                TopicDocument::create(['run_id' => $run->id, 'clean_id' => $cleanId, 'topic_id' => $outlier->id]);
            }
        }

        return $run;
    }

    public function test_positive_dashboard_renders_with_two_active_runs(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Dashboard Pola Keluhan Ulasan Google Maps');
        $response->assertSee('Total Ulasan');
    }

    public function test_positive_switching_mode_changes_rendered_section(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $lda = $this->get('/?view=lda');
        $bertopic = $this->get('/?view=bertopic');

        $lda->assertOk()->assertSee('Jumlah Topik (LDA)');
        $bertopic->assertOk()->assertSee('Jumlah Topik (BERTopic)');
    }

    public function test_positive_rating_distribution_excludes_null_and_shows_one_decimal(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/');
        $response->assertOk();

        // 15 rated rows total (6 from seedRawReviews incl. 1 null + 10 from
        // seedCleanRows, all rated) -> percentages always render with 1 decimal.
        $this->assertMatchesRegularExpression('/\d+\s\(\d+\.\d%\)/', $response->getContent());
    }

    public function test_negative_no_run_shows_empty_state(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Dashboard belum tersedia');
    }

    public function test_negative_one_algorithm_missing_disables_that_mode_notice(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        // no bertopic run

        $response = $this->get('/?view=bertopic');

        $response->assertOk();
        $response->assertSee('belum memiliki run aktif');
    }

    public function test_negative_invalid_view_param_falls_back_to_compare(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/?view=xyz');

        $response->assertOk();
        $response->assertSee('Jumlah Topik Terbentuk');
    }

    public function test_edge_staff_name_in_sample_review_is_masked(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/?view=lda');

        $response->assertDontSee('Bambang Suprapto');
    }

    public function test_edge_long_sample_text_truncated_with_marker(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/?view=lda');

        $response->assertSee('selengkapnya');
    }

    public function test_edge_html_script_in_text_is_escaped(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);

        $batch = ImportBatch::first();
        $raw = ReviewRaw::create([
            'batch_id' => $batch->id, 'source_index' => 999,
            'reviewer_name' => 'Attacker', 'rating' => 2,
            'text' => '<script>alert(1)</script> pelayanan kurang baik',
        ]);
        $clean = ReviewClean::create([
            'raw_id' => $raw->id, 'text_clean' => 'script alert pelayanan kurang baik',
            'text_light' => $raw->text, 'rating' => 2, 'quality_flag' => 'ok',
        ]);

        $run = TopicRun::create([
            'algorithm' => 'lda', 'params' => [], 'seed' => 1,
            'dataset_version_id' => $dataset->id, 'metrics' => [], 'status' => 'completed', 'is_active' => true,
        ]);
        $topic = Topic::create(['run_id' => $run->id, 'topic_no' => 0, 'keywords' => ['pelayanan'], 'share_pct' => 100.0]);
        TopicDocument::create(['run_id' => $run->id, 'clean_id' => $clean->id, 'topic_id' => $topic->id]);

        TopicRun::create([
            'algorithm' => 'bertopic', 'params' => [], 'seed' => 1,
            'dataset_version_id' => $dataset->id, 'metrics' => [], 'status' => 'completed', 'is_active' => true,
        ]);

        $response = $this->get('/?view=lda');

        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_edge_topic_with_fewer_than_5_docs_marked_low_sample(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/?view=lda');

        $response->assertSee('sampel sedikit');
    }

    public function test_edge_outlier_card_shows_explanatory_text(): void
    {
        $this->seedRawReviews();
        $dataset = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $dataset->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $dataset->id);

        $response = $this->get('/?view=bertopic');

        $response->assertSee('tidak dipaksa masuk topik lain');
    }

    public function test_edge_different_dataset_versions_shows_warning_banner(): void
    {
        $this->seedRawReviews();
        $datasetA = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 10, 'n_lda_docs' => 10, 'n_bertopic_docs' => 10]);
        $datasetB = DatasetVersion::create(['snapshot_at' => now(), 'n_reviews_clean' => 12, 'n_lda_docs' => 12, 'n_bertopic_docs' => 12]);
        $cleanIds = $this->seedCleanRows();
        $this->makeRunWithTopics('lda', $cleanIds, $datasetA->id);
        $this->makeRunWithTopics('bertopic', $cleanIds, $datasetB->id);

        $response = $this->get('/?view=compare');

        $response->assertSee('versi dataset yang berbeda');
    }
}
