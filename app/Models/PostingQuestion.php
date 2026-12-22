<?php

namespace App\Models;

use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Model;

class PostingQuestion extends Model
{
    protected function casts(): array
    {
        return ['type' => QuestionType::class, 'options' => 'array', 'required' => 'boolean'];
    }
}
