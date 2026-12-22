<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Journal d'audit : qui a fait quoi, sur quoi, quand. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?Model $subject, string $description, array $properties = []): self
    {
        $user = Auth::guard('web')->user();
        $candidate = Auth::guard('candidate')->user();

        return self::query()->create([
            'user_id' => $user?->id,
            'actor' => $user ? $user->name : ($candidate ? 'Candidat #'.$candidate->id : 'Système'),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => mb_substr($description, 0, 500),
            'properties' => $properties ?: null,
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }
}
