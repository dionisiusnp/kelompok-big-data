<?php

namespace App\Http\Controllers;

use App\Models\ReviewRaw;
use App\Models\Topic;
use App\Models\TopicRun;
use App\Services\TopicEvaluationService;
use App\Support\NamesMasker;
use App\Support\TextTruncator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    private const LOW_SAMPLE_THRESHOLD = 5;

    /**
     * period => hari ke belakang dari hari ini. "all" = tanpa filter.
     * estimated_date adalah PERKIRAAN (lihat ulasan_fix.json meta.note) —
     * diparse dari waktu relatif Google Maps, bukan tanggal pasti.
     */
    private const PERIOD_DAYS = [
        '30d' => 30,
        '90d' => 90,
        '180d' => 180,
        '365d' => 365,
    ];

    public function __construct(private readonly TopicEvaluationService $evaluationService) {}

    public function index(Request $request): View
    {
        $view = $request->query('view', 'compare');
        if (! in_array($view, ['lda', 'bertopic', 'compare'], true)) {
            $view = 'compare';
        }

        $period = $request->query('period', 'all');
        if (! isset(self::PERIOD_DAYS[$period])) {
            $period = 'all';
        }
        $dateFrom = isset(self::PERIOD_DAYS[$period])
            ? Carbon::today()->subDays(self::PERIOD_DAYS[$period])
            : null;

        $ldaRun = TopicRun::where('algorithm', 'lda')->where('is_active', true)->first();
        $bertopicRun = TopicRun::where('algorithm', 'bertopic')->where('is_active', true)->first();

        if (! $ldaRun && ! $bertopicRun) {
            return view('dashboard.index', [
                'view' => $view,
                'period' => $period,
                'empty' => true,
                'emptyMessage' => 'Belum ada run topic modeling. Jalankan pipeline import → cleaning → korpus → LDA/BERTopic terlebih dahulu.',
            ]);
        }

        $cards = $this->buildCards($view, $ldaRun, $bertopicRun, $dateFrom);
        $ratingRows = $this->buildRatingRows($dateFrom);

        return view('dashboard.index', [
            'view' => $view,
            'period' => $period,
            'empty' => false,
            'ldaRun' => $ldaRun,
            'bertopicRun' => $bertopicRun,
            'ldaAvailable' => (bool) $ldaRun,
            'bertopicAvailable' => (bool) $bertopicRun,
            'datasetVersionMismatch' => $ldaRun && $bertopicRun
                ? $ldaRun->dataset_version_id !== $bertopicRun->dataset_version_id
                : false,
            'cards' => $cards,
            'ratingRows' => $ratingRows,
            'ldaTopics' => $ldaRun ? $this->buildTopicViewModels($ldaRun, $dateFrom) : collect(),
            'bertopicTopics' => $bertopicRun ? $this->buildTopicViewModels($bertopicRun, $dateFrom) : collect(),
            'comparison' => ($ldaRun && $bertopicRun) ? $this->evaluationService->compare($ldaRun, $bertopicRun) : null,
            'singleRunEvaluation' => (! $ldaRun || ! $bertopicRun)
                ? $this->buildSingleRunEvaluation($view, $ldaRun, $bertopicRun)
                : null,
        ]);
    }

    private function buildSingleRunEvaluation(string $view, ?TopicRun $ldaRun, ?TopicRun $bertopicRun): ?array
    {
        $run = $view === 'bertopic' ? $bertopicRun : $ldaRun;

        if (! $run) {
            return null;
        }

        $metrics = $run->metrics ?? [];
        $interpretability = $this->evaluationService->runInterpretability($run);

        return [
            'algorithm' => $run->algorithm,
            'coherence_cv' => $metrics['coherence_cv'] ?? null,
            'topic_diversity' => $metrics['topic_diversity'] ?? null,
            'outlier_ratio' => $metrics['outlier_ratio'] ?? null,
            'interpretability' => $interpretability['average'],
        ];
    }

    private function buildCards(string $view, ?TopicRun $ldaRun, ?TopicRun $bertopicRun, ?Carbon $dateFrom): array
    {
        $rawQuery = ReviewRaw::query();
        if ($dateFrom) {
            $rawQuery->where('estimated_date', '>=', $dateFrom);
        }

        $totalUlasan = (clone $rawQuery)->count();
        $berteks = (clone $rawQuery)->whereNotNull('text')->count();

        $topikLabel = match ($view) {
            'lda' => 'Jumlah Topik (LDA)',
            'bertopic' => 'Jumlah Topik (BERTopic)',
            default => 'Jumlah Topik Terbentuk',
        };

        $ldaCount = $ldaRun ? $ldaRun->topics()->count() : null;
        $bertopicNonOutlier = $bertopicRun ? $bertopicRun->topics()->where('topic_no', '!=', -1)->count() : null;
        $bertopicHasOutlier = $bertopicRun ? $bertopicRun->topics()->where('topic_no', -1)->exists() : false;

        $topikValue = match ($view) {
            'lda' => $ldaCount !== null ? (string) $ldaCount : '—',
            'bertopic' => $bertopicNonOutlier !== null
                ? $bertopicNonOutlier.($bertopicHasOutlier ? ' + outlier' : '')
                : '—',
            default => ($ldaCount ?? '—').' vs '.($bertopicNonOutlier ?? '—'),
        };

        return [
            'total_ulasan' => $totalUlasan,
            'berteks' => $berteks,
            'berteks_pct' => $totalUlasan > 0 ? round($berteks / $totalUlasan * 100, 1) : 0.0,
            'avg_rating' => round((float) (clone $rawQuery)->whereNotNull('rating')->avg('rating'), 2) ?: null,
            'topik_label' => $topikLabel,
            'topik_value' => $topikValue,
        ];
    }

    private function buildRatingRows(?Carbon $dateFrom): array
    {
        $query = ReviewRaw::query()->whereNotNull('rating');
        if ($dateFrom) {
            $query->where('estimated_date', '>=', $dateFrom);
        }

        $rows = $query
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->orderByDesc('rating')
            ->get();

        $total = (int) $rows->sum('total');
        $max = (int) $rows->max('total');

        return $rows->map(function ($row) use ($total, $max) {
            return [
                'star' => $row->rating,
                'count' => $row->total,
                'pct' => $total > 0 ? round($row->total / $total * 100, 1) : 0.0,
                'bar_pct' => $max > 0 ? round($row->total / $max * 100, 1) : 0.0,
            ];
        })->all();
    }

    private function buildTopicViewModels(TopicRun $run, ?Carbon $dateFrom): \Illuminate\Support\Collection
    {
        $filteredRunTotal = null;
        if ($dateFrom) {
            $filteredRunTotal = $run->documents()
                ->whereHas('clean.raw', fn ($q) => $q->where('estimated_date', '>=', $dateFrom))
                ->count();
        }

        return $run->topics()
            ->orderByDesc('share_pct')
            ->get()
            ->map(function (Topic $topic) use ($dateFrom, $filteredRunTotal) {
                $docsQuery = $topic->documents();
                if ($dateFrom) {
                    $docsQuery->whereHas('clean.raw', fn ($q) => $q->where('estimated_date', '>=', $dateFrom));
                }

                $docCount = (clone $docsQuery)->count();
                $complaintDocs = (clone $docsQuery)
                    ->whereHas('clean', fn ($q) => $q->where('rating', '<=', 3))
                    ->count();

                $sharePct = $dateFrom
                    ? ($filteredRunTotal > 0 ? round($docCount / $filteredRunTotal * 100, 1) : 0.0)
                    : $topic->share_pct;

                $sampleDocument = (clone $docsQuery)->with('clean.raw')->first();
                $sampleText = null;

                if ($sampleDocument && $sampleDocument->clean && $sampleDocument->clean->raw) {
                    $rawText = $sampleDocument->clean->raw->text ?? '';
                    $masked = NamesMasker::maskStaffMentions($rawText);
                    $sampleText = TextTruncator::truncate($masked);
                }

                return [
                    'id' => $topic->id,
                    'topic_no' => $topic->topic_no,
                    'is_outlier' => $topic->topic_no === -1,
                    'label' => $topic->label ?? ('Topik '.$topic->topic_no),
                    'keywords' => $topic->keywords,
                    'share_pct' => $sharePct,
                    'complaint_pct' => $docCount > 0 ? round($complaintDocs / $docCount * 100, 1) : null,
                    'low_sample' => $docCount < self::LOW_SAMPLE_THRESHOLD,
                    'sample_text' => $sampleText,
                ];
            });
    }
}
