<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateImportException;
use App\Exceptions\InvalidImportFileException;
use App\Http\Requests\ImportReviewsRequest;
use App\Services\ReviewImportService;
use Illuminate\Http\JsonResponse;

class ImportController extends Controller
{
    public function __construct(private readonly ReviewImportService $importService) {}

    public function store(ImportReviewsRequest $request): JsonResponse
    {
        $path = $request->file('file')->getRealPath();

        try {
            $batch = $this->importService->import($path);
        } catch (DuplicateImportException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (InvalidImportFileException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Import selesai.',
            'batch' => $batch,
            'warning' => $batch->total_rows === 0 ? 'File tidak memuat data ulasan.' : null,
        ]);
    }
}
