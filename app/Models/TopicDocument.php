<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicDocument extends Model
{
    protected $fillable = [
        'run_id',
        'clean_id',
        'topic_id',
        'probability',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(TopicRun::class, 'run_id');
    }

    public function clean(): BelongsTo
    {
        return $this->belongsTo(ReviewClean::class, 'clean_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }
}
