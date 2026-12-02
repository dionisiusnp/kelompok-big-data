<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientCorpusException;
use App\Exceptions\PipelineOrderException;
use App\Models\DatasetVersion;
use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use App\Services\CorpusBuilderService;
use App\Services\ReviewCleaningService;
use App\Services\ReviewImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorpusBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function importAndCleanRealDataset(): void
    {
        app(ReviewImportService::class)->import(base_path('storage/app/sources/ulasan-dinamika-2026-10-28.json'));
        app(ReviewCleaningService::class)->clean();
    }

    public function test_positive_build_corpus_reports_document_counts(): void
    {
        $this->importAndCleanRealDataset();

        $version = app(CorpusBuilderService::class)->build();

        $this->assertInstanceOf(DatasetVersion::class, $version);
        $this->assertGreaterThan(100, $version->n_lda_docs);
        $this->assertGreaterThan(100, $version->n_bertopic_docs);
        $this->assertSame(
            ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])->count(),
            $version->n_reviews_clean
        );

        $this->assertFileExists(storage_path("app/corpus/lda_{$version->id}.jsonl"));
        $this->assertFileExists(storage_path("app/corpus/bertopic_{$version->id}.jsonl"));
    }

    public function test_positive_domain_stopword_not_present_in_lda_keywords(): void
    {
        $this->importAndCleanRealDataset();

        $version = app(CorpusBuilderService::class)->build();
        $lines = file(storage_path("app/corpus/lda_{$version->id}.jsonl"), FILE_IGNORE_NEW_LINES);

        $foundDomainWord = false;
        foreach ($lines as $line) {
            $doc = json_decode($line, true);
            if (in_array('kampus', $doc['tokens'], true) || in_array('universitas', $doc['tokens'], true)) {
                $foundDomainWord = true;
                break;
            }
        }

        $this->assertFalse($foundDomainWord);
    }

    public function test_negative_triggered_before_cleaning_rejected(): void
    {
        app(ReviewImportService::class)->import(base_path('storage/app/sources/ulasan-dinamika-2026-10-28.json'));
        // no cleaning run — reviews_clean is empty

        $this->expectException(PipelineOrderException::class);

        app(CorpusBuilderService::class)->buildLdaCorpus();
    }

    public function test_negative_corpus_below_100_documents_throws(): void
    {
        // small fixture (22 rows) yields far fewer than 100 usable docs after cleaning
        app(ReviewImportService::class)->import(base_path('tests/Fixtures/reviews_edge.json'));
        app(ReviewCleaningService::class)->clean();

        $this->expectException(InsufficientCorpusException::class);

        app(CorpusBuilderService::class)->buildLdaCorpus();
    }

    public function test_edge_document_empty_after_stopword_removal_excluded_from_lda(): void
    {
        $this->importAndCleanRealDataset();

        $result = app(CorpusBuilderService::class)->buildLdaCorpus();

        $this->assertArrayHasKey('excluded_short', $result);
        $this->assertGreaterThan(0, $result['excluded_short']);
    }

    public function test_edge_data_added_after_corpus_built_creates_new_version_old_run_intact(): void
    {
        $this->importAndCleanRealDataset();

        $versionOne = app(CorpusBuilderService::class)->build();
        $oldLdaPath = storage_path("app/corpus/lda_{$versionOne->id}.jsonl");
        $oldContent = file_get_contents($oldLdaPath);

        // simulate more data arriving: add a few more raw+clean rows directly
        for ($i = 0; $i < 5; $i++) {
            $raw = ReviewRaw::create([
                'batch_id' => \App\Models\ImportBatch::first()->id,
                'source_index' => 99000 + $i,
                'reviewer_name' => "Extra Reviewer {$i}",
                'rating' => 5,
                'text' => "Dosen sangat membantu dan fasilitas laboratorium lengkap nomor {$i}",
            ]);
            ReviewClean::create([
                'raw_id' => $raw->id,
                'text_clean' => "dosen sangat membantu fasilitas laboratorium lengkap nomor {$i}",
                'text_light' => "Dosen sangat membantu dan fasilitas laboratorium lengkap nomor {$i}",
                'rating' => 5,
                'quality_flag' => 'ok',
            ]);
        }

        $versionTwo = app(CorpusBuilderService::class)->build();

        $this->assertNotSame($versionOne->id, $versionTwo->id);
        $this->assertFileExists($oldLdaPath);
        $this->assertSame($oldContent, file_get_contents($oldLdaPath));
        $this->assertGreaterThanOrEqual($versionOne->n_lda_docs, $versionTwo->n_lda_docs);
    }
}
