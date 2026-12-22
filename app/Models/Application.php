<?php

namespace App\Models;

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\PublicStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dossier de candidature à un avis. */
class Application extends Model
{
    use HasFactory;

    protected $hidden = ['tracking_token'];

    protected $appends = ['full_name'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'source' => ApplicationSource::class,
            'gender' => Gender::class,
            'birth_date' => 'date:Y-m-d',
            'profile_snapshot' => 'array',
            'consent_at' => 'datetime',
            'decided_at' => 'datetime',
            'decision_notified_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->last_name.' '.$this->first_name);
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'application_document');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ApplicationAnswer::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(ApplicationStatusLog::class)->orderByDesc('id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(ScreeningScore::class);
    }

    public function participations(): HasMany
    {
        return $this->hasMany(TestParticipation::class);
    }

    public function conflictDeclarations(): HasMany
    {
        return $this->hasMany(ConflictDeclaration::class);
    }

    /** Statut montré au candidat : jamais le détail interne. */
    public function publicStatus(): PublicStatus
    {
        if ($this->status === ApplicationStatus::Desiste || $this->decision_notified_at !== null || $this->posting->status->isFinal()) {
            return PublicStatus::Clos;
        }

        return match ($this->status) {
            ApplicationStatus::Recue => PublicStatus::Recue,
            ApplicationStatus::Convoque => PublicStatus::Convoque,
            default => PublicStatus::EnCours,
        };
    }

    /** Numéro réduit à ses chiffres, sans indicatif 229, pour la détection des doublons. */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        $digits = preg_replace('/^(00)?229(?=\d{8,10}$)/', '', $digits);

        return $digits === '' ? null : $digits;
    }

    protected static function booted(): void
    {
        static::saving(function (Application $application) {
            $application->phone_normalized = self::normalizePhone($application->phone);
            $application->email = $application->email ? mb_strtolower(trim($application->email)) : null;
        });
    }
}
