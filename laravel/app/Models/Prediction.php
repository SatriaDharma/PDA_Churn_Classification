<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prediction extends Model
{
    protected $primaryKey = 'pred_id';
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['input_data' => 'array', 'predicted_at' => 'datetime'];
    }

    public function riskLabel(): string
    {
        $p = $this->churn_probability;
        return match (true) {
            $p >= 0.75 => 'Tinggi',
            $p >= 0.5 => 'Sedang',
            $p >= 0.25 => 'Rendah',
            default => 'Sangat rendah',
        };
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(MlModel::class, 'model_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
