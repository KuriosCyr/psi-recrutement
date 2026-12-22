<?php

namespace App\Services;

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus;
use App\Enums\DocumentType;
use App\Enums\QuestionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Dépôt d'une candidature : en ligne (avec ou sans compte) ou saisie par le RH (e-mail, papier). */
class ApplicationSubmission
{
    public function __construct(private DocumentService $documents) {}

    /**
     * @param  array  $data  identité, motivation, documents [{token,type}], document_ids, answers {question_id: valeur}
     */
    public function submitOnline(JobPosting $posting, array $data, ?Candidate $candidate): Application
    {
        if (! $posting->isOpen()) {
            throw new BusinessRuleException('Cet avis n\'accepte plus de candidatures.');
        }

        $identity = $candidate
            ? [...$candidate->only(['first_name', 'last_name', 'email', 'phone', 'birth_date', 'city', 'nationality']), 'gender' => $candidate->gender?->value]
            : collect($data)->only(['first_name', 'last_name', 'email', 'phone', 'gender', 'birth_date', 'city', 'nationality'])->all();
        $identity['email'] = mb_strtolower(trim((string) $identity['email']));

        // Une seule candidature par personne et par avis (évite aussi les doubles envois sur connexion instable).
        $existing = fn () => $posting->applications()->whereNull('withdrawn_at')->where('status', '!=', ApplicationStatus::Desiste)
            ->where(fn ($q) => $q->where('email', $identity['email'])->when($candidate, fn ($w) => $w->orWhere('candidate_id', $candidate->id)))
            ->first();
        if ($application = $existing()) {
            $this->refuseDuplicate($posting, $application);
        }

        try {
            return $this->store($posting, $data, $candidate, $identity);
        } catch (UniqueConstraintViolationException $e) {
            // Deux envois au même instant : la base n'en garde qu'un.
            $this->refuseDuplicate($posting, $existing() ?? throw $e);
        }
    }

    /**
     * N'importe qui peut postuler avec l'adresse d'un autre. Le titulaire de l'adresse reçoit donc le lien de suivi
     * du dossier existant : il peut le retirer puis déposer sa propre candidature.
     */
    private function refuseDuplicate(JobPosting $posting, Application $existing): never
    {
        RateLimiter::attempt("candidature-existante:{$existing->id}", 1, fn () => Notifier::send($existing->email, 'candidature_existante', [
            'prenom' => $existing->first_name, 'nom' => $existing->last_name, 'poste' => $posting->title,
            'reference' => $posting->reference, 'dossier' => $existing->reference,
            'lien' => route('suivi.show', [$existing->reference, $existing->tracking_token]),
        ]), 600);

        throw new BusinessRuleException('Une candidature existe déjà pour cet avis avec cette adresse e-mail. Son lien de suivi vient d\'être envoyé à cette adresse : si vous n\'en êtes pas l\'auteur ou voulez la remplacer, retirez-la depuis ce lien puis postulez de nouveau.');
    }

    private function store(JobPosting $posting, array $data, ?Candidate $candidate, array $identity): Application
    {
        return DB::transaction(function () use ($posting, $data, $candidate, $identity) {
            $application = $this->create($posting, [
                ...$identity,
                'candidate_id' => $candidate?->id,
                'motivation' => $data['motivation'] ?? null,
                'profile_snapshot' => $candidate?->profileSnapshot(),
                'source' => ApplicationSource::EnLigne,
                'active_key' => Application::activeKey($posting->id, $identity['email']),
                'consent_at' => now(),
            ]);

            $documentIds = [];
            if ($candidate && ! empty($data['document_ids'])) {
                $documentIds = $candidate->documents()->whereIn('id', $data['document_ids'])->pluck('id')->all();
            }
            foreach ($data['documents'] ?? [] as $upload) {
                $documentIds[] = $this->documents->fromTemporary($upload['token'], DocumentType::from($upload['type']), $candidate)->id;
            }
            $application->documents()->sync($documentIds);

            if (! $application->documents()->where('type', DocumentType::Cv)->exists()) {
                throw new BusinessRuleException('Joignez votre CV pour envoyer votre candidature.');
            }

            $this->saveAnswers($application, $posting, $data['answers'] ?? [], $candidate);
            AuditLog::record('dossier.depot', $application, "Candidature {$application->reference} déposée en ligne pour {$posting->reference}");

            Notifier::send($application->email, 'candidature_recue', [
                'prenom' => $application->first_name, 'nom' => $application->last_name, 'poste' => $posting->title,
                'reference' => $posting->reference, 'dossier' => $application->reference,
                'lien' => $candidate ? route('candidat.tableau') : route('suivi.show', [$application->reference, $application->tracking_token]),
            ]);

            return $application;
        });
    }

    /**
     * Saisie par le RH d'un dossier reçu par e-mail ou sur papier. La source est tracée.
     *
     * @param  array<int, array{file: UploadedFile, type: string}>  $files
     */
    public function enterManually(JobPosting $posting, array $data, array $files, User $user): Application
    {
        if ($posting->isFrozen()) {
            throw new BusinessRuleException('L\'avis est clos : aucun dossier ne peut être ajouté.');
        }

        return DB::transaction(function () use ($posting, $data, $files, $user) {
            $application = $this->create($posting, [
                ...collect($data)->only(['first_name', 'last_name', 'email', 'phone', 'gender', 'birth_date', 'city', 'nationality', 'motivation', 'source', 'source_note'])->all(),
                'entered_by' => $user->id,
                'consent_at' => null,
            ], $user);

            foreach ($files as $file) {
                $application->documents()->attach($this->documents->fromUpload($file['file'], DocumentType::from($file['type']))->id);
            }
            AuditLog::record('dossier.saisie', $application, "Dossier {$application->reference} saisi par le RH (source : {$application->source->label()})");

            return $application;
        });
    }

    private function create(JobPosting $posting, array $attributes, ?User $actor = null): Application
    {
        do {
            $reference = 'C-'.now()->format('y').'-'.Str::upper(Str::random(6));
        } while (Application::query()->where('reference', $reference)->exists());

        $application = Application::query()->create([
            ...$attributes,
            'job_posting_id' => $posting->id,
            'reference' => $reference,
            'tracking_token' => Str::random(48),
            'status' => ApplicationStatus::Recue,
        ]);
        $application->statusLogs()->create([
            'from_status' => null, 'to_status' => ApplicationStatus::Recue->value,
            'user_id' => $actor?->id, 'actor' => $actor?->name ?? 'Candidat', 'reason' => 'Dépôt du dossier',
        ]);

        return $application->setRelation('posting', $posting);
    }

    private function saveAnswers(Application $application, JobPosting $posting, array $answers, ?Candidate $candidate): void
    {
        foreach ($posting->questions as $question) {
            $value = $answers[$question->id] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $attributes = ['posting_question_id' => $question->id, 'value' => (string) $value];
            if ($question->type === QuestionType::Fichier) {
                $document = $this->documents->fromTemporary((string) $value, DocumentType::Autre, $candidate);
                $application->documents()->attach($document->id);
                $attributes = ['posting_question_id' => $question->id, 'value' => $document->original_name, 'document_id' => $document->id];
            }
            $application->answers()->create($attributes);
        }
    }
}
