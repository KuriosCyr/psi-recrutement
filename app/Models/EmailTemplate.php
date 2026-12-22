<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected function casts(): array
    {
        return ['variables' => 'array'];
    }

    /**
     * Remplace les variables {{ nom }} du gabarit.
     *
     * @return array{subject: string, body: string}
     */
    public function render(array $data): array
    {
        $replace = fn (string $text) => preg_replace_callback(
            '/\{\{\s*([a-z_]+)\s*\}\}/',
            fn ($m) => (string) ($data[$m[1]] ?? ''),
            $text,
        );

        return ['subject' => $replace($this->subject), 'body' => $replace($this->body)];
    }
}
