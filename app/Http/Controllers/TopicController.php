<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTopicNameRequest;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;

class TopicController extends Controller
{
    public function update(UpdateTopicNameRequest $request, Topic $topic): JsonResponse
    {
        $topic->update([
            'label' => $request->input('label'),
            'label_source' => 'manual',
        ]);

        return response()->json(['message' => 'Nama topik tersimpan.', 'topic' => $topic]);
    }
}
