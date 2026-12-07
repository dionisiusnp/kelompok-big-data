<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTopicNameRequest;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class TopicController extends Controller
{
    public function update(UpdateTopicNameRequest $request, Topic $topic): JsonResponse|RedirectResponse
    {
        $topic->update([
            'label' => $request->input('label'),
            'label_source' => 'manual',
        ]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Nama topik tersimpan.', 'topic' => $topic]);
        }

        return redirect()->route('admin.index')->with('success', "Nama topik #{$topic->id} tersimpan.");
    }
}
