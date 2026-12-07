<?php

namespace App\Http\Controllers;

use App\Exceptions\EmptyRawReviewsException;
use App\Exceptions\SlangDictionaryMissingException;
use App\Services\ReviewCleaningService;
use Illuminate\Http\RedirectResponse;

class CleaningController extends Controller
{
    public function store(ReviewCleaningService $cleaningService): RedirectResponse
    {
        try {
            $stats = $cleaningService->clean();
        } catch (EmptyRawReviewsException|SlangDictionaryMissingException $e) {
            return redirect()->route('admin.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.index')->with('success', 'Cleaning selesai: '.json_encode($stats));
    }
}
