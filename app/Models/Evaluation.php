<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Evaluation extends Model
{
    protected $primaryKey = 'eval_id';
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['confusion_matrix' => 'array', 'roc_curve' => 'array', 'feature_scores' => 'array'];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(MlModel::class, 'model_id');
    }
}
