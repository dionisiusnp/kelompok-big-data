<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TopicRun extends Model
{
    protected $fillable = [
        'algorithm',
        'params',
        'seed',
        'n_docs',
        'dataset_version_id',
        'metrics',
        'status',
        'is_active',
        'model_path',
    ];

    protected $casts = [
        'params' => 'array',
        'metrics' => 'array',
        'is_active' => 'boolean',
    ];

    public function datasetVersion(): BelongsTo
    {
        return $this->belongsTo(DatasetVersion::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class, 'run_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TopicDocument::class, 'run_id');
    }
}
