<?php

namespace App\Models;

use App\Enums\CriterionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ScreeningCriterion extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['type' => CriterionType::class, 'max_score' => 'float', 'weight' => 'float'];
    }
}
