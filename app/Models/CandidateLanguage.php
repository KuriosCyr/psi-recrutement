<?php

namespace App\Models;

use App\Enums\LanguageLevel;
use Illuminate\Database\Eloquent\Model;

class CandidateLanguage extends Model
{
    protected function casts(): array
    {
        return ['level' => LanguageLevel::class];
    }
}
