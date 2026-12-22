<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TestParticipation extends Model
{
    protected function casts(): array
    {
        return ['convoked_at' => 'datetime', 'reminder_sent_at' => 'datetime', 'absent' => 'boolean', 'score' => 'float'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(Test::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function attempt(): HasOne
    {
        return $this->hasOne(QcmAttempt::class);
    }
}
