<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PreprocessingRun extends Model
{
    protected $primaryKey = 'prep_id';
    public const UPDATED_AT = null;
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reference_date' => 'date',
            'median_values' => 'array',
            'feature_columns' => 'array',
            'stage_results' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function usesSmote(): bool
    {
        return $this->imbalance_method === 'smote';
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class, 'dataset_id');
    }

    public function models(): HasMany
    {
        return $this->hasMany(MlModel::class, 'prep_id');
    }
}
