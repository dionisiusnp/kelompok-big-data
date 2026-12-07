<?php

namespace App\Http\Controllers;

use App\Models\DatasetVersion;
use App\Models\ImportBatch;
use App\Models\ReviewClean;
use App\Models\ReviewRaw;
use App\Models\TopicRun;
use Illuminate\Contracts\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        $latestBatch = ImportBatch::latest('id')->first();
        $latestDatasetVersion = DatasetVersion::latest('id')->first();

        $runs = TopicRun::with('topics')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.index', [
            'latestBatch' => $latestBatch,
            'rawCount' => ReviewRaw::count(),
            'cleanCount' => ReviewClean::whereIn('quality_flag', ['ok', 'too_short'])->count(),
            'ratingMismatchEmpty' => ReviewClean::where('rating_text_signal', 'empty_text')->count(),
            'ratingMismatchShort' => ReviewClean::where('rating_text_signal', 'short_text')->count(),
            'latestDatasetVersion' => $latestDatasetVersion,
            'runs' => $runs,
        ]);
    }
}
