<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewClean extends Model
{
    protected $table = 'reviews_clean';

    protected $fillable = [
        'raw_id',
        'text_clean',
        'text_light',
        'rating',
        'is_reply_removed',
        'quality_flag',
        'rating_text_signal',
        'estimated_date',
    ];

    protected $casts = [
        'is_reply_removed' => 'boolean',
        'estimated_date' => 'date',
    ];

    public function raw(): BelongsTo
    {
        return $this->belongsTo(ReviewRaw::class, 'raw_id');
    }
}
