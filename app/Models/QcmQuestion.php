<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QcmQuestion extends Model
{
    protected function casts(): array
    {
        return ['options' => 'array', 'points' => 'float', 'is_active' => 'boolean'];
    }
}
