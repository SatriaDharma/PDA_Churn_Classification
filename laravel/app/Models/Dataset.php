<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dataset extends Model
{
    protected $primaryKey = 'dataset_id';
    public $timestamps = false;
    protected $fillable = ['user_id', 'file_name', 'total_rows', 'is_active', 'uploaded_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'uploaded_at' => 'datetime'];
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->first();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(CustomerRecord::class, 'dataset_id');
    }

    public function preprocessingRuns(): HasMany
    {
        return $this->hasMany(PreprocessingRun::class, 'dataset_id');
    }

    public function latestRun(): ?PreprocessingRun
    {
        return $this->preprocessingRuns()->orderByDesc('prep_id')->first();
    }
}
