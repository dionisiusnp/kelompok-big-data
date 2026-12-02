<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $fillable = [
        'filename',
        'checksum_sha256',
        'total_rows',
        'accepted',
        'rejected',
        'status',
    ];

    public function reviewsRaw(): HasMany
    {
        return $this->hasMany(ReviewRaw::class, 'batch_id');
    }
}
