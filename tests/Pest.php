<?php

use App\Enums\ApplicationStatus;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\CommitteeMember;
use App\Models\JobPosting;
use App\Models\User;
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
