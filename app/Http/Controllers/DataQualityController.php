<?php

namespace App\Http\Controllers;

use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use Illuminate\Http\JsonResponse;

class DataQualityController extends Controller
{
    public function index(): JsonResponse
    {
        $totalRaw = ReviewRaw::count();
        $noText = ReviewRaw::whereNull('text')->count();

        $breakdown = ReviewClean::query()
            ->selectRaw('quality_flag, count(*) as total')
            ->groupBy('quality_flag')
            ->pluck('total', 'quality_flag');

        $ratingDistribution = ReviewRaw::query()
            ->whereNotNull('rating')
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->orderByDesc('rating')
            ->pluck('total', 'rating');

        return response()->json([
            'total_raw' => $totalRaw,
            'no_text' => $noText,
            'clean_breakdown' => $breakdown,
            'rating_distribution' => $ratingDistribution,
        ]);
    }
}
