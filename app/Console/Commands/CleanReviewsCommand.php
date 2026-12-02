<?php

namespace App\Console\Commands;

use App\Exceptions\EmptyRawReviewsException;
use App\Exceptions\SlangDictionaryMissingException;
use App\Services\ReviewCleaningService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reviews:clean')]
#[Description('Bersihkan reviews_raw menjadi reviews_clean (idempoten)')]
class CleanReviewsCommand extends Command
{
    public function handle(ReviewCleaningService $cleaningService): int
    {
        try {
            $stats = $cleaningService->clean();
        } catch (EmptyRawReviewsException|SlangDictionaryMissingException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Cleaning selesai.');
        foreach ($stats as $key => $value) {
            $this->line("  {$key}: {$value}");
        }

        return self::SUCCESS;
    }
}
