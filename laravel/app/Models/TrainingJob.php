<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingJob extends Model
{
    protected $primaryKey = 'tj_id';
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'progress' => 'array',
            'selection' => 'array',
            'result_imported' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function preprocessingRun(): BelongsTo
    {
        return $this->belongsTo(PreprocessingRun::class, 'prep_id');
    }

    public function models(): HasMany
    {
        return $this->hasMany(MlModel::class, 'job_id', 'job_id');
    }

    public static function latestOne(): ?self
    {
        return static::orderByDesc('tj_id')->first();
    }

    /** Pelatihan terakhir yang hasilnya sudah masuk ke ml_models dan evaluations. */
    public static function latestImported(): ?self
    {
        return static::where('status', 'finished')->where('result_imported', true)->orderByDesc('tj_id')->first();
    }
}
