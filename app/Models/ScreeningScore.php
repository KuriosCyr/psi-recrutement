<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScreeningScore extends Model
{
    protected function casts(): array
    {
        return ['passed' => 'boolean', 'score' => 'float'];
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(ScreeningCriterion::class, 'screening_criterion_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
