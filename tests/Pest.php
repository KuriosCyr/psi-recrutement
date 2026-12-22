<?php

use App\Enums\ApplicationStatus;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\CommitteeMember;
use App\Models\JobPosting;
use App\Models\ScreeningCriterion;
use App\Models\User;
use App\Services\ScreeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Unit/Modeles');
pest()->extend(TestCase::class)->in('Unit/Enums', 'Unit/Calcul');

/*
|--------------------------------------------------------------------------
| Raccourcis de test
|--------------------------------------------------------------------------
*/

function rh(): User
{
    return User::factory()->rh()->create();
}

function drh(): User
{
    return User::factory()->drh()->create();
}

function admin(): User
{
    return User::factory()->admin()->create();
}

function manager(): User
{
    return User::factory()->manager()->create();
}

/** Membre du personnel sans rôle particulier (ne voit que les avis où il siège). */
function agent(): User
{
    return User::factory()->create();
}

function candidat(array $attributes = []): Candidate
{
    return Candidate::factory()->create($attributes);
}

function avis(PostingStatus $status = PostingStatus::Publie, array $attributes = []): JobPosting
{
    return JobPosting::factory()->status($status)->create($attributes);
}

function dossier(JobPosting $posting, ApplicationStatus $status = ApplicationStatus::Recue, array $attributes = []): Application
{
    return Application::factory()->status($status)->create(['job_posting_id' => $posting->id] + $attributes);
}

/** Fait siéger un membre du personnel au comité d'un avis. */
function membre(JobPosting $posting, CommitteeRole $role = CommitteeRole::Membre, ?User $user = null): User
{
    $user ??= agent();
    CommitteeMember::query()->create(['job_posting_id' => $posting->id, 'user_id' => $user->id, 'role' => $role]);

    return $user->fresh();
}

/** Envoie un fichier provisoire comme le fait le navigateur et renvoie son jeton. */
function televerser(string $name = 'cv.pdf', string $mime = 'application/pdf', int $kilobytes = 200): string
{
    return test()->postJson('/televersements', ['file' => UploadedFile::fake()->create($name, $kilobytes, $mime)])
        ->assertOk()->json('token');
}

/**
 * Avis en présélection avec une grille type : un critère éliminatoire (diplôme),
 * expérience /10 poids 2, motivation /5 poids 1.
 *
 * @return array{0: JobPosting, 1: ScreeningCriterion, 2: ScreeningCriterion, 3: ScreeningCriterion}
 */
function avisAvecGrille(PostingStatus $status = PostingStatus::Preselection): array
{
    $posting = avis($status);
    $diplome = ScreeningCriterion::factory()->eliminatory()->create(['job_posting_id' => $posting->id, 'position' => 0]);
    $experience = ScreeningCriterion::factory()->create(['job_posting_id' => $posting->id, 'label' => 'Expérience', 'max_score' => 10, 'weight' => 2, 'position' => 1]);
    $motivation = ScreeningCriterion::factory()->create(['job_posting_id' => $posting->id, 'label' => 'Motivation', 'max_score' => 5, 'weight' => 1, 'position' => 2]);

    return [$posting, $diplome, $experience, $motivation];
}

/** Déclare l'absence de conflit puis note un dossier, comme le ferait le membre. */
function noter(User $member, Application $application, bool $diplome, float $experience, float $motivation): void
{
    $criteria = $application->posting->criteria()->get();
    $service = app(ScreeningService::class);
    $service->declareConflicts($application->posting, $member, [$application->id => ['has_conflict' => false]]);
    $service->saveScores($application, $member, [
        $criteria[0]->id => ['passed' => $diplome],
        $criteria[1]->id => ['score' => $experience],
        $criteria[2]->id => ['score' => $motivation],
    ]);
}
