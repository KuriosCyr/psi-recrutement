<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterviewQuestion extends Model
{
    protected function casts(): array
    {
        return ['max_score' => 'float'];
    }
}
