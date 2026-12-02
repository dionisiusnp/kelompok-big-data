<?php

namespace App\Console\Commands;

use App\Exceptions\DuplicateImportException;
use App\Exceptions\InvalidImportFileException;
use App\Services\ReviewImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reviews:import {path}')]
#[Description('Import ulasan dari file JSON ke reviews_raw')]
class ImportReviewsCommand extends Command
{
    public function handle(ReviewImportService $importService): int
    {
        $path = $this->argument('path');

        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        try {
            $batch = $importService->import($path);
        } catch (DuplicateImportException|InvalidImportFileException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Import selesai. Batch #{$batch->id}: total={$batch->total_rows}, accepted={$batch->accepted}, rejected={$batch->rejected}");

        if ($batch->total_rows === 0) {
            $this->warn('File tidak memuat data ulasan.');
        }

        return self::SUCCESS;
    }
}
