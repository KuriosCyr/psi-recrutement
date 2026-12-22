<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcmAttempt extends Model
{
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime', 'answers' => 'array', 'score' => 'float'];
    }

    public function participation(): BelongsTo
    {
        return $this->belongsTo(TestParticipation::class, 'test_participation_id');
    }
}
