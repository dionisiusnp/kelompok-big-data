<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTopicRatingRequest;
use App\Models\Topic;
use App\Models\TopicRating;
use Illuminate\Http\JsonResponse;

class TopicRatingController extends Controller
{
    public function store(StoreTopicRatingRequest $request, Topic $topic): JsonResponse
    {
        $rating = TopicRating::create([
            'topic_id' => $topic->id,
            'rater' => $request->input('rater'),
            'score' => $request->input('score'),
            'note' => $request->input('note'),
        ]);

        return response()->json(['message' => 'Penilaian tersimpan.', 'rating' => $rating], 201);
    }
}
