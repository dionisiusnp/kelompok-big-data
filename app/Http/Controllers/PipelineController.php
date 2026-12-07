<?php

namespace App\Http\Controllers;

use App\Models\ReviewClean;
use App\Models\TopicDocument;
use App\Models\TopicRun;
use App\Services\CorpusBuilderService;
use App\Support\NamesMasker;
use App\Support\SlangDictionary;
use App\Support\TextNormalizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PipelineController extends Controller
{
    public function index(Request $request, CorpusBuilderService $corpusBuilder): View
    {
        $cleanId = $request->query('clean_id');

        $clean = $cleanId
            ? ReviewClean::with('raw')->find($cleanId)
            : $this->pickDefaultSample($request->boolean('random'));

        if (! $clean || ! $clean->raw) {
            return view('admin.pipeline', [
                'empty' => true,
                'sampleIds' => $this->sampleIdPool(),
            ]);
        }

        $raw = $clean->raw;

        $ldaRun = TopicRun::where('algorithm', 'lda')->where('is_active', true)->first();
        $bertopicRun = TopicRun::where('algorithm', 'bertopic')->where('is_active', true)->first();

        $ldaDoc = $ldaRun
            ? TopicDocument::where('run_id', $ldaRun->id)->where('clean_id', $clean->id)->with('topic')->first()
            : null;
        $bertopicDoc = $bertopicRun
            ? TopicDocument::where('run_id', $bertopicRun->id)->where('clean_id', $clean->id)->with('topic')->first()
            : null;

        $usable = in_array($clean->quality_flag, ['ok', 'too_short'], true);
        $ldaTokens = ($usable && $clean->text_clean) ? $corpusBuilder->tokenizeForLda($clean->text_clean) : [];
        $ldaIncluded = $usable && $clean->text_clean && $corpusBuilder->isMeaningfulForLda($ldaTokens);
        $bertopicIncluded = $usable && $clean->text_light && trim($clean->text_light) !== '';

        $cleaningExplain = null;
        $newlineCount = 0;
        if ($usable && ! $clean->is_reply_removed && $raw->text) {
            $cleaningExplain = TextNormalizer::explainCleanNormalize($raw->text, SlangDictionary::load());
            $newlineCount = substr_count($raw->text, "\n") + substr_count($raw->text, "\r");
        }

        return view('admin.pipeline', [
            'empty' => false,
            'sampleIds' => $this->sampleIdPool(),
            'clean' => $clean,
            'raw' => $raw,
            'maskedName' => NamesMasker::maskReviewerName($raw->reviewer_name),
            'usable' => $usable,
            'cleaningExplain' => $cleaningExplain,
            'newlineCount' => $newlineCount,
            'ldaTokens' => $ldaTokens,
            'ldaIncluded' => $ldaIncluded,
            'bertopicIncluded' => $bertopicIncluded,
            'ldaRun' => $ldaRun,
            'bertopicRun' => $bertopicRun,
            'ldaDoc' => $ldaDoc,
            'bertopicDoc' => $bertopicDoc,
        ]);
    }

    private function pickDefaultSample(bool $forceRandom = false): ?ReviewClean
    {
        $ldaRun = TopicRun::where('algorithm', 'lda')->where('is_active', true)->first();
        $bertopicRun = TopicRun::where('algorithm', 'bertopic')->where('is_active', true)->first();

        if ($ldaRun && $bertopicRun) {
            $query = TopicDocument::where('run_id', $ldaRun->id)
                ->whereIn('clean_id', function ($q) use ($bertopicRun) {
                    $q->select('clean_id')->from('topic_documents')->where('run_id', $bertopicRun->id);
                });

            $cleanId = $forceRandom ? $query->inRandomOrder()->value('clean_id') : $query->value('clean_id');

            if ($cleanId) {
                return ReviewClean::with('raw')->find($cleanId);
            }
        }

        return ReviewClean::with('raw')
            ->whereIn('quality_flag', ['ok', 'too_short'])
            ->whereHas('raw', fn ($q) => $q->whereNotNull('text'))
            ->inRandomOrder()
            ->first();
    }

    private function sampleIdPool(): array
    {
        return ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])
            ->inRandomOrder()
            ->limit(6)
            ->pluck('id')
            ->all();
    }
}
