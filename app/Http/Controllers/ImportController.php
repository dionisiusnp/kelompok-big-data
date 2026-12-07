<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateImportException;
use App\Exceptions\InvalidImportFileException;
use App\Http\Requests\ImportReviewsRequest;
use App\Services\ReviewImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ImportController extends Controller
{
    public function __construct(private readonly ReviewImportService $importService) {}

    public function store(ImportReviewsRequest $request): JsonResponse|RedirectResponse
    {
        $path = $request->file('file')->getRealPath();

        try {
            $batch = $this->importService->import($path);
        } catch (DuplicateImportException|InvalidImportFileException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->route('admin.index')->with('error', $e->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Import selesai.',
                'batch' => $batch,
                'warning' => $batch->total_rows === 0 ? 'File tidak memuat data ulasan.' : null,
            ]);
        }

        return redirect()->route('admin.index')->with(
            'success',
            "Import selesai. Batch #{$batch->id}: total={$batch->total_rows}, accepted={$batch->accepted}, rejected={$batch->rejected}."
        );
    }
}
