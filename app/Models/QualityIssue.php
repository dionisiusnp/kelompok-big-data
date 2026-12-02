<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityIssue extends Model
{
    protected $fillable = [
        'raw_id',
        'issue_type',
        'detail',
    ];

    public function raw(): BelongsTo
    {
        return $this->belongsTo(ReviewRaw::class, 'raw_id');
    }
}
