<?php

namespace App\Models;

use App\Enums\PostingType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobAlert extends Model
{
    protected function casts(): array
    {
        return ['posting_type' => PostingType::class, 'confirmed_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
