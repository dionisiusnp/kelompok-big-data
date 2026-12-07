<?php

namespace App\Services;

use App\Exceptions\InsufficientCorpusException;
use App\Exceptions\PipelineOrderException;
use App\Models\DatasetVersion;
use App\Models\ReviewClean;
use App\Support\StopwordsId;

class CorpusBuilderService
{
    private const MIN_CORPUS_SIZE = 100;

    private const MIN_TOKEN_LENGTH = 3;

    private const MIN_MEANINGFUL_TOKENS = 3;

    public function build(): DatasetVersion
    {
        $this->guardPipelineOrder();

        $lda = $this->buildLdaCorpus();
        $bertopic = $this->buildBertopicCorpus();

        return DatasetVersion::create([
            'snapshot_at' => now(),
            'n_reviews_clean' => ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])->count(),
            'n_lda_docs' => $lda['n_docs'],
            'n_bertopic_docs' => $bertopic['n_docs'],
        ]);
    }

    public function buildLdaCorpus(): array
    {
        $this->guardPipelineOrder();

        $docs = ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])
            ->whereNotNull('text_clean')
            ->get(['id', 'text_clean']);

        $lines = [];
        $excludedShort = 0;

        foreach ($docs as $doc) {
            $tokens = $this->tokenizeForLda($doc->text_clean);

            if (count($tokens) < self::MIN_MEANINGFUL_TOKENS) {
                $excludedShort++;

                continue;
            }

            $lines[] = json_encode(['clean_id' => $doc->id, 'tokens' => $tokens]);
        }

        if (count($lines) < self::MIN_CORPUS_SIZE) {
            throw new InsufficientCorpusException('Korpus LDA tidak cukup: data tidak cukup (< '.self::MIN_CORPUS_SIZE.' dokumen).');
        }

        $version = DatasetVersion::max('id') + 1;
        $path = "corpus/lda_{$version}.jsonl";
        $this->writeCorpusFile($path, $lines);

        return [
            'n_docs' => count($lines),
            'excluded_short' => $excludedShort,
            'path' => $path,
        ];
    }

    public function buildBertopicCorpus(): array
    {
        $this->guardPipelineOrder();

        $docs = ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])
            ->whereNotNull('text_light')
            ->get(['id', 'text_light']);

        $lines = [];

        foreach ($docs as $doc) {
            if (trim($doc->text_light) === '') {
                continue;
            }

            $lines[] = json_encode(['clean_id' => $doc->id, 'text' => $doc->text_light]);
        }

        if (count($lines) < self::MIN_CORPUS_SIZE) {
            throw new InsufficientCorpusException('Korpus BERTopic tidak cukup: data tidak cukup (< '.self::MIN_CORPUS_SIZE.' dokumen).');
        }

        $version = DatasetVersion::max('id') + 1;
        $path = "corpus/bertopic_{$version}.jsonl";
        $this->writeCorpusFile($path, $lines);

        return [
            'n_docs' => count($lines),
            'path' => $path,
        ];
    }

    public function tokenizeForLda(string $textClean): array
    {
        $words = preg_split('/\s+/u', trim($textClean), -1, PREG_SPLIT_NO_EMPTY);

        $tokens = array_filter($words, function (string $word) {
            return mb_strlen($word) >= self::MIN_TOKEN_LENGTH && ! StopwordsId::isStopword($word);
        });

        return array_values($tokens);
    }

    public function isMeaningfulForLda(array $tokens): bool
    {
        return count($tokens) >= self::MIN_MEANINGFUL_TOKENS;
    }

    private function writeCorpusFile(string $relativePath, array $lines): void
    {
        $fullPath = storage_path("app/{$relativePath}");
        $directory = dirname($fullPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($fullPath, implode("\n", $lines));
    }

    private function guardPipelineOrder(): void
    {
        if (ReviewClean::count() === 0) {
            throw new PipelineOrderException('Cleaning belum dijalankan. Jalankan reviews:clean terlebih dahulu sebelum membangun korpus.');
        }
    }
}
