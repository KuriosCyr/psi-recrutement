<?php

namespace App\Models;

use App\Enums\ContractType;
use App\Enums\PostingStatus;
use App\Enums\PostingType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Avis de recrutement. */
class JobPosting extends Model
{
    use HasFactory;

    /** Paramètres de calcul propres à l'avis (valeurs par défaut prises dans les paramètres généraux). */
    public const SETTING_KEYS = ['poids_preselection', 'poids_epreuves', 'seuil_preselection', 'seuil_ecart'];

    protected function casts(): array
    {
        return [
            'type' => PostingType::class,
            'contract_type' => ContractType::class,
            'status' => PostingStatus::class,
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
            'ended_at' => 'datetime',
            'alerts_sent_at' => 'datetime',
            'grid_locked_at' => 'datetime',
            'rules_locked_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(RecruitmentRequest::class, 'recruitment_request_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PostingQuestion::class)->orderBy('position');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function committeeMembers(): HasMany
    {
        return $this->hasMany(CommitteeMember::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(ScreeningCriterion::class)->orderBy('position');
    }

    public function tests(): HasMany
    {
        return $this->hasMany(Test::class)->orderBy('position');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(FinalReport::class)->orderByDesc('version');
    }

    /** Avis visibles sur le portail public : publiés, ouverts et non échus. */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', PostingStatus::Publie)
            ->where(fn ($q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>=', now()));
    }

    public function isOpen(): bool
    {
        return $this->status === PostingStatus::Publie
            && ($this->opens_at === null || $this->opens_at->lte(now()))
            && ($this->closes_at === null || $this->closes_at->gte(now()));
    }

    /** L'avis est figé après validation du rapport final ou annulation. */
    public function isFrozen(): bool
    {
        return $this->status->isFinal();
    }

    public function isGridLocked(): bool
    {
        return $this->grid_locked_at !== null;
    }

    public function setting(string $key): float
    {
        // Avis enregistré avec un seul poids : l'autre est son complément à 100.
        $other = ['poids_preselection' => 'poids_epreuves', 'poids_epreuves' => 'poids_preselection'][$key] ?? null;
        if ($other !== null && ! isset($this->settings[$key]) && isset($this->settings[$other])) {
            return 100 - (float) $this->settings[$other];
        }

        return (float) ($this->settings[$key] ?? Setting::get($key));
    }

    /** @return array<string, float> */
    public function scoringSettings(): array
    {
        $out = [];
        foreach (self::SETTING_KEYS as $key) {
            $out[$key] = $this->setting($key);
        }

        return $out;
    }
}
