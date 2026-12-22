<?php

namespace App\Models;

use App\Enums\CommitteeRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommitteeMember extends Model
{
    protected function casts(): array
    {
        return ['role' => CommitteeRole::class, 'last_reminded_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    /** Un observateur assiste mais ne note pas. */
    public function canScore(): bool
    {
        return $this->role !== CommitteeRole::Observateur;
    }
}
