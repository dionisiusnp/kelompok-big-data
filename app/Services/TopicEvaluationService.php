<?php

namespace App\Services;

use App\Models\Topic;
use App\Models\TopicRun;

class TopicEvaluationService
{
    /**
     * Selisih absolut di bawah ambang ini dianggap "seri" — tidak ada
     * pemenang dipaksa (overview FR-6: "selisih < 0,01 ditampilkan seri").
     */
    private const SERI_THRESHOLD = 0.01;

    private const MIN_RATERS_PER_TOPIC = 2;

    public function compare(TopicRun $ldaRun, TopicRun $bertopicRun): array
    {
        $ldaMetrics = $ldaRun->metrics ?? [];
        $bertopicMetrics = $bertopicRun->metrics ?? [];

        return [
            'dataset_version_mismatch' => $ldaRun->dataset_version_id !== $bertopicRun->dataset_version_id,
            'topic_count' => [
                'lda' => $ldaRun->topics()->count(),
                'bertopic' => $bertopicRun->topics()->where('topic_no', '!=', -1)->count(),
            ],
            'coherence_cv' => $this->metricComparison(
                $ldaMetrics['coherence_cv'] ?? null,
                $bertopicMetrics['coherence_cv'] ?? null,
                higherIsBetter: true,
            ),
            'topic_diversity' => $this->metricComparison(
                $ldaMetrics['topic_diversity'] ?? null,
                $bertopicMetrics['topic_diversity'] ?? null,
                higherIsBetter: true,
            ),
            'outlier_ratio' => [
                'lda' => null,
                'bertopic' => $bertopicMetrics['outlier_ratio'] ?? null,
                'winner' => 'n/a',
                'reason' => 'LDA tidak memiliki konsep outlier (semua dokumen masuk topik).',
            ],
            'interpretability' => $this->metricComparison(
                $this->runInterpretability($ldaRun)['average'],
                $this->runInterpretability($bertopicRun)['average'],
                higherIsBetter: true,
            ),
        ];
    }

    public function topicInterpretability(Topic $topic): array
    {
        $raterCount = $topic->ratings()->select('rater')->distinct()->count();

        if ($raterCount < self::MIN_RATERS_PER_TOPIC) {
            return ['average' => null, 'rater_count' => $raterCount, 'status' => 'insufficient'];
        }

        return [
            'average' => round($topic->ratings()->avg('score'), 2),
            'rater_count' => $raterCount,
            'status' => 'ok',
        ];
    }

    public function runInterpretability(TopicRun $run): array
    {
        $topics = $run->topics()->where('topic_no', '!=', -1)->get();

        $scored = $topics
            ->map(fn (Topic $topic) => $this->topicInterpretability($topic))
            ->filter(fn (array $result) => $result['status'] === 'ok');

        if ($scored->isEmpty()) {
            return ['average' => null, 'status' => 'insufficient', 'reason' => 'Belum cukup penilai.'];
        }

        return [
            'average' => round($scored->avg('average'), 2),
            'status' => 'ok',
        ];
    }

    private function metricComparison(?float $lda, ?float $bertopic, bool $higherIsBetter): array
    {
        if ($lda === null || $bertopic === null) {
            return [
                'lda' => $lda,
                'bertopic' => $bertopic,
                'winner' => 'n/a',
                'reason' => 'N/A — salah satu nilai belum dapat dihitung.',
            ];
        }

        $diff = abs($lda - $bertopic);

        if ($diff < self::SERI_THRESHOLD) {
            return ['lda' => $lda, 'bertopic' => $bertopic, 'winner' => 'seri', 'reason' => null];
        }

        $ldaWins = $higherIsBetter ? $lda > $bertopic : $lda < $bertopic;

        return [
            'lda' => $lda,
            'bertopic' => $bertopic,
            'winner' => $ldaWins ? 'lda' : 'bertopic',
            'reason' => null,
        ];
    }
}
