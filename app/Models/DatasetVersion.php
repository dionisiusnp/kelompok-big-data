<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DatasetVersion extends Model
{
    protected $fillable = [
        'snapshot_at',
        'n_reviews_clean',
        'n_lda_docs',
        'n_bertopic_docs',
    ];

    protected $casts = [
        'snapshot_at' => 'datetime',
    ];

    public function topicRuns(): HasMany
    {
        return $this->hasMany(TopicRun::class);
    }
}
