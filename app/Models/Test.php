<?php

namespace App\Models;

use App\Enums\TestType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Épreuve d'un avis : test écrit, pratique, entretien ou QCM en ligne. */
class Test extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => TestType::class,
            'scheduled_at' => 'datetime',
            'max_score' => 'float',
            'weight' => 'float',
            'eliminatory_threshold' => 'float',
        ];
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    public function participations(): HasMany
    {
        return $this->hasMany(TestParticipation::class);
    }

    public function interviewQuestions(): HasMany
    {
        return $this->hasMany(InterviewQuestion::class)->orderBy('position');
    }

    public function qcmQuestions(): BelongsToMany
    {
        return $this->belongsToMany(QcmQuestion::class, 'qcm_question_test')->withPivot('position')->orderByPivot('position');
    }
}
