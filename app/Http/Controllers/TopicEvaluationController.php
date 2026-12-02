<?php

namespace App\Http\Controllers;

use App\Models\TopicRun;
use App\Services\TopicEvaluationService;
use Illuminate\Http\JsonResponse;

class TopicEvaluationController extends Controller
{
    public function show(TopicEvaluationService $evaluationService): JsonResponse
    {
        $ldaRun = TopicRun::where('algorithm', 'lda')->where('is_active', true)->first();
        $bertopicRun = TopicRun::where('algorithm', 'bertopic')->where('is_active', true)->first();

        if (! $ldaRun || ! $bertopicRun) {
            return response()->json([
                'empty' => true,
                'message' => 'Salah satu algoritma belum memiliki run aktif. Jalankan pipeline untuk LDA dan BERTopic terlebih dahulu.',
                'missing' => [
                    'lda' => ! $ldaRun,
                    'bertopic' => ! $bertopicRun,
                ],
            ]);
        }

        return response()->json([
            'empty' => false,
            'comparison' => $evaluationService->compare($ldaRun, $bertopicRun),
        ]);
    }
}
