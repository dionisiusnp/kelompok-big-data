<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientCorpusException;
use App\Exceptions\PipelineOrderException;
use App\Services\CorpusBuilderService;
use Illuminate\Http\RedirectResponse;

class CorpusController extends Controller
{
    public function store(CorpusBuilderService $corpusBuilder): RedirectResponse
    {
        try {
            $version = $corpusBuilder->build();
        } catch (InsufficientCorpusException|PipelineOrderException $e) {
            return redirect()->route('admin.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.index')->with(
            'success',
            "Korpus versi #{$version->id} dibangun: LDA {$version->n_lda_docs} dok, BERTopic {$version->n_bertopic_docs} dok."
        );
    }
}
