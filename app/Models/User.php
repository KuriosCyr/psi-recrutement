<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/** Membre du personnel (guard « web »). Les candidats sont dans App\Models\Candidate. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'microsoft_id',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'role' => Role::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function committeeMemberships(): HasMany
    {
        return $this->hasMany(CommitteeMember::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isDrh(): bool
    {
        return $this->role === Role::Drh;
    }

    /** RH ou DRH. */
    public function isHr(): bool
    {
        return $this->role->isHr();
    }

    public function membershipFor(JobPosting $posting): ?CommitteeMember
    {
        return $this->committeeMemberships->firstWhere('job_posting_id', $posting->id);
    }

    /**
     * RH ou DRH qui peut gérer cet avis. Qui évalue des candidats ou a un conflit d'intérêts en cours
     * sur l'un d'eux ne gère pas le même avis : il verrait les notes des autres et déciderait pour un proche.
     */
    public function handles(JobPosting $posting): bool
    {
        return $this->isHr()
            && ! $this->membershipFor($posting)?->canScore()
            && ! ConflictDeclaration::query()->where('user_id', $this->id)->where('job_posting_id', $posting->id)->where('has_conflict', true)->exists();
    }

    public function sitsOn(JobPosting $posting): bool
    {
        return $this->membershipFor($posting) !== null;
    }
}
