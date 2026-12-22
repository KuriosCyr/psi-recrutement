<?php

namespace App\Models;

use App\Enums\Gender;
use App\Notifications\CandidateResetPassword;
use App\Notifications\CandidateVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Candidat externe (guard « candidate »). N'a jamais accès à l'espace interne. */
class Candidate extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $hidden = ['password', 'remember_token'];

    protected $appends = ['full_name'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'consent_at' => 'datetime',
            'birth_date' => 'date:Y-m-d',
            'password' => 'hashed',
            'gender' => Gender::class,
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function educations(): HasMany
    {
        return $this->hasMany(CandidateEducation::class)->orderByDesc('year');
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(CandidateExperience::class)->orderByDesc('start_date');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(CandidateLanguage::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new CandidateVerifyEmail);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new CandidateResetPassword($token));
    }

    /** Photographie du profil figée dans le dossier au moment du dépôt. */
    public function profileSnapshot(): array
    {
        return [
            'educations' => $this->educations->map->only(['degree', 'field', 'institution', 'year'])->all(),
            'experiences' => $this->experiences->map(fn ($e) => [
                'title' => $e->title, 'employer' => $e->employer,
                'start_date' => $e->start_date?->format('Y-m-d'), 'end_date' => $e->end_date?->format('Y-m-d'),
                'description' => $e->description,
            ])->all(),
            'languages' => $this->languages->map(fn ($l) => ['language' => $l->language, 'level' => $l->level->label()])->all(),
        ];
    }
}
