<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReviewRaw extends Model
{
    protected $table = 'reviews_raw';

    protected $fillable = [
        'batch_id',
        'source_index',
        'reviewer_name',
        'rating',
        'text',
        'avatar_url',
        'review_id',
        'date_text',
        'duration_value',
        'duration_unit',
        'estimated_date',
    ];

    protected $casts = [
        'estimated_date' => 'date',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'batch_id');
    }

    public function clean(): HasOne
    {
        return $this->hasOne(ReviewClean::class, 'raw_id');
    }

    public function qualityIssues(): HasMany
    {
        return $this->hasMany(QualityIssue::class, 'raw_id');
    }
}
