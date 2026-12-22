<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterviewScore extends Model
{
    protected function casts(): array
    {
        return ['score' => 'float'];
    }
}
