<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Topic extends Model
{
    protected $fillable = [
        'run_id',
        'topic_no',
        'label',
        'label_source',
        'keywords',
        'share_pct',
        'complaint_pct',
    ];

    protected $casts = [
        'keywords' => 'array',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(TopicRun::class, 'run_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TopicDocument::class, 'topic_id');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(TopicRating::class, 'topic_id');
    }
}
