<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => DocumentType::Cv,
            'original_name' => 'cv.pdf',
            'path' => 'candidats/'.Str::random(20).'.pdf',
            'mime' => 'application/pdf',
            'size' => 120000,
        ];
    }
}
