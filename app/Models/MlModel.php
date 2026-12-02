<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MlModel extends Model
{
    protected $table = 'ml_models';
    protected $primaryKey = 'model_id';
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['hyperparameters' => 'array', 'is_best' => 'boolean', 'trained_at' => 'datetime'];
    }

    /** Model yang dipakai sistem untuk prediksi (hasil penentuan model terbaik, subbab 3.5.7). */
    public static function best(): ?self
    {
        return static::with('preprocessingRun')->where('is_best', true)->orderByDesc('model_id')->first();
    }

    public function label(): string
    {
        $smote = $this->preprocessingRun?->usesSmote() ? 'dengan SMOTE' : 'tanpa SMOTE';
        return trim(($this->scenario ? $this->scenario.' – ' : '').$this->algorithm.' '.$smote);
    }

    public function preprocessingRun(): BelongsTo
    {
        return $this->belongsTo(PreprocessingRun::class, 'prep_id');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(Evaluation::class, 'model_id');
    }
}
