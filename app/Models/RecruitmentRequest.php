<?php

namespace App\Models;

use App\Enums\ContractType;
use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Demande de recrutement exprimée par un manager. */
class RecruitmentRequest extends Model
{
    use HasFactory;

    protected $hidden = ['tor_path'];

    protected function casts(): array
    {
        return [
            'contract_type' => ContractType::class,
            'status' => RequestStatus::class,
            'desired_start_date' => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function posting(): HasOne
    {
        return $this->hasOne(JobPosting::class);
    }
}
