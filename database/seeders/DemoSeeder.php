<?php

namespace Database\Seeders;

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Enums\ContractType;
use App\Enums\PostingStatus;
use App\Enums\PostingType;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Enums\TestType;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\ConflictDeclaration;
use App\Models\Department;
use App\Models\Document;
use App\Models\InterviewScore;
use App\Models\JobAlert;
use App\Models\JobPosting;
use App\Models\QcmQuestion;
use App\Models\RecruitmentRequest;
use App\Models\ScreeningScore;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Models\User;
use App\Services\ApplicationStateMachine;
use App\Services\DecisionService;
use App\Services\ReportService;
use App\Services\Scoring\PostingScoreService;
use App\Services\ScoringRules;
use App\Services\TestService;
use App\Support\EmailTemplates;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\Support\Benin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jeu de démonstration : données entièrement fictives (noms, villes et numéros béninois vraisemblables).
 * 5 avis à des étapes différentes (+ 1 stage ouvert), 60 candidats, comités, notes, épreuves, un rapport final validé.
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<int, array> personnes fictives : prénom, nom, genre, e-mail, téléphone, ville, compte candidat éventuel */
    private array $people = [];

    private int $cursor = 0;

    private ApplicationStateMachine $machine;

    /** Mot de passe haché, commun à tous les comptes de démonstration. */
    private string $password;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Le jeu de démonstration crée des comptes fictifs : il est interdit en production. Lancez : php artisan db:seed --class=InitialSeeder');
        }
        // « password » seulement sur un poste de développement. Sur un serveur de démonstration, un mot de passe tiré au hasard.
        $plain = app()->environment('local', 'testing') ? 'password' : Str::password(16, symbols: false);
        $this->password = Hash::make($plain);
        $this->command?->warn("Mot de passe des comptes de démonstration : {$plain}");

        mt_srand(2026);
        Mail::fake(); // Aucun e-mail réel pendant le chargement de la démo.
        $this->machine = app(ApplicationStateMachine::class);
        EmailTemplates::sync();

        $departments = collect(Benin::DEPARTEMENTS)->mapWithKeys(fn ($name) => [$name => Department::query()->create(['name' => $name])]);
        $this->seedStaff($departments);
        Auth::guard('web')->setUser($this->staff['rh']); // Le journal d'audit attribue les actions de démo au RH.
        $this->seedPeople();
        $this->seedQcmBank();

        $this->postingOpen($departments);
        $this->postingInternship($departments);
        $this->postingScreening($departments);
        $this->postingTests($departments);
        $this->postingDeliberation($departments);
        $this->postingFinished($departments);

        // Demandes en attente, pour la démonstration du circuit de validation.
        $this->request('Chauffeur-coursier', RequestStatus::Brouillon, $departments['Logistique et approvisionnement'], 'manager');
        $this->request('Chargé(e) de communication digitale', RequestStatus::Soumise, $departments['Marketing social et communication'], 'manager2');
        $rejected = $this->request('Assistant(e) administratif(ve) supplémentaire', RequestStatus::Rejetee, $departments['Finances et administration'], 'manager');
        $rejected->update(['decided_by' => $this->staff['drh']->id, 'decided_at' => now()->subDays(3), 'rejection_reason' => 'Poste non prévu au budget de l\'exercice en cours. À représenter au prochain exercice.']);

        JobAlert::query()->create(['email' => 'alerte.demo@exemple.bj', 'posting_type' => PostingType::Offre, 'token' => Str::random(48), 'confirmed_at' => now()]);
        Auth::guard('web')->forgetUser();
    }

    private function seedStaff($departments): void
    {
        $accounts = [
            'admin' => ['Fiacre Hounsou', Role::Admin, 'Administrateur des systèmes', 'Systèmes d\'information'],
            'drh' => ['Clarisse Gandonou', Role::Drh, 'Directrice des Ressources humaines', 'Ressources humaines'],
            'rh' => ['Romaric Sossa', Role::Rh, 'Chargé des Ressources humaines', 'Ressources humaines'],
            'rh2' => ['Edwige Amoussou', Role::Rh, 'Assistante Ressources humaines', 'Ressources humaines'],
            'manager' => ['Théophile Dansou', Role::Manager, 'Directeur des programmes', 'Programmes santé'],
            'manager2' => ['Yasmine Idrissou', Role::Manager, 'Responsable marketing social', 'Marketing social et communication'],
            'comite' => ['Narcisse Tchibozo', Role::Comite, 'Responsable suivi-évaluation', 'Suivi-évaluation et recherche'],
            'comite2' => ['Ghislaine Montcho', Role::Comite, 'Cheffe comptable', 'Finances et administration'],
            'comite3' => ['Wilfried Avocè', Role::Comite, 'Responsable logistique', 'Logistique et approvisionnement'],
            'comite4' => ['Prisca Vodounou', Role::Comite, 'Conseillère technique santé', 'Programmes santé'],
        ];
        foreach ($accounts as $key => [$name, $role, $title, $department]) {
            $this->staff[$key] = User::query()->create([
                'name' => $name, 'email' => "{$key}@psi-benin.test", 'password' => $this->password, 'email_verified_at' => now(),
                'role' => $role, 'job_title' => $title, 'department_id' => $departments[$department]->id, 'is_active' => true,
            ]);
        }
    }

    /** 60 personnes fictives, dont 20 avec un espace candidat. */
    private function seedPeople(): void
    {
        $used = [];
        for ($i = 0; $i < 60; $i++) {
            do {
                [$first, $last, $gender] = Benin::person();
            } while (isset($used["$first $last"]));
            $used["$first $last"] = true;
            $person = [
                'first_name' => $first, 'last_name' => $last, 'gender' => $gender, 'email' => Benin::email($first, $last, $i),
                'phone' => Benin::phone(), 'city' => Benin::pick(Benin::VILLES), 'nationality' => 'Béninoise',
                'birth_date' => Carbon::create(mt_rand(1982, 2001), mt_rand(1, 12), mt_rand(1, 28))->format('Y-m-d'), 'candidate' => null,
            ];
            if ($i < 20) {
                $person['email'] = $i === 0 ? 'candidat@exemple.bj' : $person['email'];
                $person['candidate'] = $this->candidateAccount($person);
            }
            $this->people[] = $person;
        }
    }

    private function candidateAccount(array $p): Candidate
    {
        $candidate = Candidate::query()->create([
            ...collect($p)->except(['candidate'])->all(),
            'password' => $this->password, 'email_verified_at' => now(), 'consent_at' => now()->subDays(mt_rand(5, 90)), 'consent_version' => '2026-01',
        ]);
        [$degree, $field] = Benin::pick(Benin::DIPLOMES);
        $candidate->educations()->create(['degree' => $degree, 'field' => $field, 'institution' => Benin::pick(Benin::ECOLES), 'year' => mt_rand(2008, 2023)]);
        foreach (range(1, mt_rand(1, 3)) as $n) {
            $start = now()->subYears($n * 2 + 1)->startOfMonth();
            $candidate->experiences()->create([
                'title' => Benin::pick(Benin::POSTES), 'employer' => Benin::pick(Benin::EMPLOYEURS), 'start_date' => $start,
                'end_date' => $n === 1 ? null : $start->addMonths(mt_rand(10, 22)), 'description' => 'Planification des activités, suivi des indicateurs et rédaction des rapports.',
            ]);
        }
        $candidate->languages()->createMany([['language' => 'Français', 'level' => 'courant'], ['language' => Benin::pick(['Fon', 'Yoruba', 'Bariba', 'Dendi', 'Goun', 'Mina']), 'level' => 'natif'], ['language' => 'Anglais', 'level' => Benin::pick(['debutant', 'intermediaire', 'courant'])]]);
        $this->cv($p, $candidate);

        return $candidate;
    }

    /** Petit CV fictif en PDF, pour que la visionneuse ait quelque chose à montrer. */
    private function cv(array $p, ?Candidate $candidate = null): Document
    {
        [$degree, $field] = Benin::pick(Benin::DIPLOMES);
        $html = "<html><body style='font-family: DejaVu Sans; font-size: 11pt'><h2>{$p['first_name']} ".mb_strtoupper($p['last_name'])."</h2><p>{$p['city']}, Bénin — {$p['phone']} — {$p['email']}</p>"
            .'<h3>Formation</h3><p>'.$degree.' en '.$field.', '.Benin::pick(Benin::ECOLES).'</p><h3>Expérience</h3><p>'.Benin::pick(Benin::POSTES).', '.Benin::pick(Benin::EMPLOYEURS).' (3 ans)</p>'
            .'<p style="color:#999; margin-top:40pt">Document fictif généré pour la démonstration.</p></body></html>';
        $path = 'candidats/demo/'.Str::random(32).'.pdf';
        Storage::disk('local')->put($path, Pdf::loadHTML($html)->output());

        return Document::query()->create([
            'candidate_id' => $candidate?->id, 'type' => 'cv', 'original_name' => 'CV-'.Str::slug($p['last_name'].'-'.$p['first_name']).'.pdf',
            'path' => $path, 'mime' => 'application/pdf', 'size' => Storage::disk('local')->size($path),
        ]);
    }

    private function request(string $title, RequestStatus $status, Department $department, string $manager, ContractType $contract = ContractType::Cdd): RecruitmentRequest
    {
        return RecruitmentRequest::query()->create([
            'user_id' => $this->staff[$manager]->id, 'department_id' => $department->id, 'title' => $title,
            'justification' => 'Besoin lié à l\'extension des activités du projet et à la charge de travail actuelle de l\'équipe.',
            'budget_line' => 'PRJ-'.mt_rand(100, 999).' / '.mt_rand(6100, 6190), 'contract_type' => $contract, 'positions_count' => 1,
            'desired_start_date' => now()->addMonths(2)->startOfMonth(), 'location' => 'Cotonou', 'status' => $status,
            'submitted_at' => $status === RequestStatus::Brouillon ? null : now()->subDays(mt_rand(4, 12)),
        ]);
    }

    private function posting(array $attributes, Department $department, PostingStatus $status, int $publishedDaysAgo, int $closesInDays, string $manager = 'manager'): JobPosting
    {
        static $n = 0;
        $n++;
        $request = $this->request($attributes['title'], RequestStatus::Validee, $department, $manager, $attributes['contract_type'] ?? ContractType::Cdd);
        $request->update(['submitted_at' => now()->subDays($publishedDaysAgo + 12), 'decided_by' => $this->staff['drh']->id, 'decided_at' => now()->subDays($publishedDaysAgo + 8)]);
        $reference = sprintf('PSI-BJ-%d-%03d', now()->year, $n);

        return JobPosting::query()->create([
            'type' => PostingType::Offre, 'contract_type' => ContractType::Cdd, 'location' => 'Cotonou', 'positions_count' => 1,
            'profile' => "- Diplôme universitaire (Bac+3 au minimum) dans un domaine pertinent\n- Au moins 3 ans d'expérience à un poste similaire, de préférence en ONG\n- Maîtrise du français ; l'anglais est un atout\n- Rigueur, sens de l'organisation et esprit d'équipe",
            ...$attributes,
            'recruitment_request_id' => $request->id, 'created_by' => $this->staff['rh']->id, 'department_id' => $department->id,
            'reference' => $reference, 'slug' => Str::slug($attributes['title']).'-'.Str::lower($reference), 'status' => $status,
            'opens_at' => now()->subDays($publishedDaysAgo), 'published_at' => now()->subDays($publishedDaysAgo),
            'closes_at' => now()->addDays($closesInDays)->setTime(17, 0), 'closed_at' => $closesInDays < 0 ? now()->addDays($closesInDays)->setTime(17, 0) : null,
            'alerts_sent_at' => now()->subDays($publishedDaysAgo),
        ]);
    }

    /** Crée le dossier de la prochaine personne fictive pour un avis. */
    private function apply(JobPosting $posting, int $daysAgo, string $source = 'en_ligne'): Application
    {
        $p = $this->people[$this->cursor++ % count($this->people)];
        $candidate = $source === 'en_ligne' ? $p['candidate'] : null;
        $application = Application::query()->create([
            ...collect($p)->except(['candidate'])->all(),
            'job_posting_id' => $posting->id, 'candidate_id' => $candidate?->id, 'reference' => 'C-'.now()->format('y').'-'.Str::upper(Str::random(6)), 'tracking_token' => Str::random(48),
            'motivation' => 'Je souhaite mettre mon expérience au service des programmes de santé de PSI Bénin.',
            'profile_snapshot' => $candidate?->profileSnapshot(), 'source' => $source, 'source_note' => $source === 'papier' ? 'Dossier déposé au secrétariat' : ($source === 'email' ? 'Reçu sur recrutement@psi-benin.test' : null),
            'entered_by' => $source === 'en_ligne' ? null : $this->staff['rh2']->id, 'status' => S::Recue, 'consent_at' => $source === 'en_ligne' ? now()->subDays($daysAgo) : null,
            'created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo),
        ]);
        $application->statusLogs()->create(['to_status' => 'recue', 'actor' => $source === 'en_ligne' ? 'Candidat' : $this->staff['rh2']->name, 'reason' => 'Dépôt du dossier', 'created_at' => now()->subDays($daysAgo)]);
        $application->documents()->attach(($candidate?->documents()->first() ?? $this->cv($p))->id);

        return $application->setRelation('posting', $posting);
    }

    private function committee(JobPosting $posting, array $keys, ?string $observer = null): array
    {
        $members = [];
        foreach ($keys as $i => $key) {
            $posting->committeeMembers()->create(['user_id' => $this->staff[$key]->id, 'role' => $i === 0 ? CommitteeRole::President : CommitteeRole::Membre]);
            $members[] = $this->staff[$key];
        }
        if ($observer) {
            $posting->committeeMembers()->create(['user_id' => $this->staff[$observer]->id, 'role' => CommitteeRole::Observateur]);
        }

        return $members;
    }

    private function grid(JobPosting $posting): array
    {
        return [
            $posting->criteria()->create(['label' => 'Diplôme requis (Bac+3 au minimum)', 'type' => 'eliminatoire', 'guidance' => 'Vérifier le diplôme joint au dossier.', 'position' => 0]),
            $posting->criteria()->create(['label' => 'Expérience pertinente', 'type' => 'note', 'max_score' => 20, 'weight' => 3, 'guidance' => '5 points par tranche de deux années à un poste comparable.', 'position' => 1]),
            $posting->criteria()->create(['label' => 'Adéquation de la formation', 'type' => 'note', 'max_score' => 10, 'weight' => 2, 'guidance' => 'Lien entre la spécialité et le poste.', 'position' => 2]),
            $posting->criteria()->create(['label' => 'Qualité du dossier et motivation', 'type' => 'note', 'max_score' => 10, 'weight' => 1, 'guidance' => 'Clarté du CV, soin, motivation exprimée.', 'position' => 3]),
        ];
    }

    /** Un membre déclare l'absence de conflit puis note un dossier. $level (0 à 1) règle la qualité du dossier. */
    private function score(User $member, Application $application, array $criteria, float $level, bool $diploma = true): void
    {
        ConflictDeclaration::query()->firstOrCreate(['user_id' => $member->id, 'application_id' => $application->id], ['job_posting_id' => $application->job_posting_id, 'has_conflict' => false, 'declared_at' => now()->subDays(2)]);
        foreach ($criteria as $c) {
            $noise = mt_rand(-10, 10) / 100;
            ScreeningScore::query()->create([
                'application_id' => $application->id, 'screening_criterion_id' => $c->id, 'user_id' => $member->id,
                'passed' => $c->type->value === 'eliminatoire' ? $diploma : null,
                'score' => $c->type->value === 'note' ? round(max(0, min(1, $level + $noise)) * $c->max_score * 2) / 2 : null,
            ]);
        }
        app(ScoringRules::class)->lock($application->posting);
        $application->posting->grid_locked_at ??= now()->subDays(2);
        $application->posting->save();
    }

    private function move(Application $application, S $to, ?string $reason = null): void
    {
        $this->machine->transition($application, $to, $this->staff['rh'], $reason);
    }

    /** Présélection complète : tous les membres notent, puis le RH valide. Retourne les présélectionnés. */
    private function screen(JobPosting $posting, array $applications, array $members, array $criteria, array $levels): array
    {
        $shortlisted = [];
        foreach ($applications as $i => $application) {
            $this->move($application, S::EnExamen, 'Ouverture de la présélection');
            $level = $levels[$i % count($levels)];
            foreach ($members as $member) {
                $this->score($member, $application, $criteria, $level, $level > 0.25);
            }
            if ($level >= 0.6) {
                $this->move($application, S::Preselectionne, 'Présélection validée par le RH');
                $shortlisted[] = $application;
            } else {
                $this->move($application, S::Ecarte, $level > 0.25 ? 'Note de présélection inférieure au seuil de 60/100' : 'Critère éliminatoire non rempli (diplôme requis)');
            }
        }

        return $shortlisted;
    }

    private function seedQcmBank(): void
    {
        $questions = [
            ['Santé publique', 'Quel est le principal vecteur du paludisme ?', ['La mouche tsé-tsé', 'Le moustique anophèle femelle', 'Le moustique Aedes', 'La tique'], 1],
            ['Santé publique', 'Que signifie le sigle PF en santé de la reproduction ?', ['Prévention familiale', 'Planification familiale', 'Protection de la femme', 'Prise en charge financière'], 1],
            ['Santé publique', 'Quel outil sert à suivre la croissance d\'un enfant de moins de 5 ans ?', ['Le partogramme', 'La courbe de croissance', 'Le registre de stock', 'L\'ordonnancier'], 1],
            ['Santé publique', 'Le marketing social vise d\'abord à…', ['maximiser le profit', 'faire adopter un comportement favorable à la santé', 'réduire les stocks', 'recruter du personnel'], 1],
            ['Gestion de projet', 'Dans un cadre logique, un « indicateur » sert à…', ['fixer le budget', 'mesurer l\'atteinte d\'un résultat', 'décrire le contexte', 'nommer l\'équipe'], 1],
            ['Gestion de projet', 'Que désigne le « chemin critique » d\'un projet ?', ['La liste des risques', 'La suite de tâches qui détermine la durée minimale', 'Le budget maximal', 'L\'organigramme'], 1],
            ['Gestion de projet', 'Un objectif SMART est notamment…', ['secret', 'mesurable', 'modulable', 'mensuel'], 1],
            ['Gestion de projet', 'Quel document fixe les attentes d\'une mission de consultance ?', ['Le bon de commande', 'Les termes de référence', 'Le rapport annuel', 'La fiche de paie'], 1],
            ['Comptabilité', 'Dans le système SYSCOHADA, la classe 6 regroupe…', ['les immobilisations', 'les charges', 'les produits', 'les capitaux'], 1],
            ['Comptabilité', 'Un rapprochement bancaire consiste à…', ['ouvrir un compte', 'comparer le relevé de banque et les écritures comptables', 'payer les fournisseurs', 'calculer la TVA'], 1],
            ['Comptabilité', 'Quelle pièce justifie une dépense auprès d\'un bailleur ?', ['Un message oral', 'Une facture conforme et acquittée', 'Un brouillon', 'Une estimation'], 1],
            ['Comptabilité', 'Un budget est d\'abord…', ['un relevé des dépenses passées', 'une prévision chiffrée des recettes et des dépenses', 'un contrat de travail', 'un inventaire'], 1],
        ];
        foreach ($questions as [$category, $text, $options, $correct]) {
            QcmQuestion::query()->create(['category' => $category, 'text' => $text, 'options' => $options, 'correct_option' => $correct, 'points' => 1]);
        }
    }

    /** Avis 1 — Publié et ouvert : 9 dossiers reçus, dont un doublon possible et deux saisies manuelles. */
    private function postingOpen($departments): void
    {
        $posting = $this->posting([
            'title' => 'Chargé(e) de suivi-évaluation', 'summary' => 'Suivi des indicateurs et appui à la qualité des données des projets de santé communautaire.',
            'description' => "Sous la supervision du Responsable suivi-évaluation, le ou la titulaire assure la collecte, l'analyse et la qualité des données des projets.\n\n**Principales responsabilités**\n\n- Tenir à jour le système de suivi des indicateurs\n- Organiser les missions de vérification de la qualité des données\n- Former les équipes de terrain aux outils de collecte\n- Contribuer aux rapports destinés aux bailleurs",
        ], $departments['Suivi-évaluation et recherche'], PostingStatus::Publie, 9, 12);
        $posting->questions()->createMany([
            ['label' => 'Combien d\'années d\'expérience avez-vous en suivi-évaluation ?', 'type' => 'choix', 'options' => ['Moins de 2 ans', '2 à 5 ans', 'Plus de 5 ans'], 'required' => true, 'position' => 0],
            ['label' => 'Maîtrisez-vous DHIS2 ?', 'type' => 'oui_non', 'required' => true, 'position' => 1],
        ]);
        foreach (range(1, 7) as $i) {
            $this->apply($posting, mt_rand(0, 8));
        }
        $paper = $this->apply($posting, 2, 'papier');
        $this->apply($posting, 1, 'email');
        // Doublon possible : même téléphone qu'un dossier en ligne, écrit autrement.
        $paper->update(['phone' => str_replace(['+229 ', ' '], ['', '-'], $posting->applications()->first()->phone)]);
    }

    /** Avis bonus — un stage ouvert, pour montrer les filtres du portail. */
    private function postingInternship($departments): void
    {
        $posting = $this->posting([
            'title' => 'Stagiaire en communication', 'type' => PostingType::Stage, 'contract_type' => ContractType::Stage, 'location' => 'Parakou',
            'summary' => 'Stage de six mois auprès de l\'équipe marketing social de l\'antenne de Parakou.',
            'description' => "Stage de six mois, avec indemnité.\n\n- Appuyer la production de supports de sensibilisation\n- Animer les pages sociales de l'antenne\n- Participer aux activités de terrain",
            'profile' => "- Étudiant(e) en fin de cycle ou jeune diplômé(e) en communication\n- Aisance rédactionnelle\n- Maîtrise d'une langue locale du Borgou appréciée",
        ], $departments['Marketing social et communication'], PostingStatus::Publie, 3, 18, 'manager2');
        foreach (range(1, 3) as $i) {
            $this->apply($posting, mt_rand(0, 2));
        }
    }

    /** Avis 2 — Présélection en cours : deux membres ont fini, le troisième est en retard ; un écart important et un conflit déclaré. */
    private function postingScreening($departments): void
    {
        $posting = $this->posting([
            'title' => 'Assistant(e) de programme santé communautaire', 'location' => 'Abomey-Calavi', 'positions_count' => 2,
            'summary' => 'Appui à la mise en œuvre des activités de santé communautaire dans le département de l\'Atlantique.',
            'description' => "Le ou la titulaire appuie la coordination des activités communautaires.\n\n- Planifier et suivre les activités des relais communautaires\n- Assurer le lien avec les zones sanitaires\n- Préparer les rapports d'activité mensuels",
        ], $departments['Programmes santé'], PostingStatus::Preselection, 30, -6);
        [$a, $b, $c] = $this->committee($posting, ['manager', 'comite', 'comite4'], 'comite3');
        $criteria = $this->grid($posting);
        $applications = [];
        foreach (range(1, 14) as $i) {
            $applications[] = $this->apply($posting, mt_rand(8, 28), $i === 14 ? 'email' : 'en_ligne');
        }
        $levels = [0.85, 0.7, 0.45, 0.9, 0.65, 0.2, 0.75, 0.55, 0.8, 0.6, 0.35, 0.72, 0.5, 0.68];
        foreach ($applications as $i => $application) {
            $this->move($application, S::EnExamen, 'Ouverture de la présélection');
            $this->score($a, $application, $criteria, $levels[$i], $levels[$i] > 0.25);
            $this->score($c, $application, $criteria, $levels[$i], $levels[$i] > 0.25);
            if ($i < 7) {
                $this->score($b, $application, $criteria, $levels[$i] + ($i === 3 ? -0.45 : 0), $levels[$i] > 0.25); // un écart important volontaire
            }
        }
        ConflictDeclaration::query()->create(['job_posting_id' => $posting->id, 'user_id' => $b->id, 'application_id' => $applications[8]->id, 'has_conflict' => true, 'comment' => 'Ancien collègue direct', 'declared_at' => now()->subDay()]);
    }

    /** Avis 3 — Épreuves en cours : QCM terminé, test écrit noté, entretiens à venir. */
    private function postingTests($departments): void
    {
        $posting = $this->posting([
            'title' => 'Comptable principal(e)', 'contract_type' => ContractType::Cdi,
            'summary' => 'Tenue de la comptabilité des projets et préparation des rapports financiers destinés aux bailleurs.',
            'description' => "Rattaché(e) à la Cheffe comptable, le ou la titulaire garantit la fiabilité des comptes.\n\n- Tenir la comptabilité générale et analytique (SYSCOHADA)\n- Préparer les rapprochements bancaires et les clôtures mensuelles\n- Contrôler les pièces justificatives\n- Préparer les rapports financiers des projets",
        ], $departments['Finances et administration'], PostingStatus::Epreuves, 45, -20);
        $members = $this->committee($posting, ['comite2', 'rh2', 'manager']);
        $shortlisted = $this->screen($posting, array_map(fn () => $this->apply($posting, mt_rand(22, 43)), range(1, 11)), $members, $this->grid($posting), [0.9, 0.72, 0.4, 0.8, 0.66, 0.15, 0.75, 0.5, 0.3, 0.85, 0.55]);

        $qcm = Test::query()->create(['job_posting_id' => $posting->id, 'type' => TestType::Qcm, 'title' => 'QCM de comptabilité', 'scheduled_at' => now()->subDays(6), 'max_score' => 20, 'weight' => 1, 'duration_minutes' => 20, 'position' => 1]);
        $qcm->qcmQuestions()->sync(QcmQuestion::query()->where('category', 'Comptabilité')->pluck('id')->values()->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());
        $written = Test::query()->create(['job_posting_id' => $posting->id, 'type' => TestType::Ecrit, 'title' => 'Test écrit : cas pratique comptable', 'scheduled_at' => now()->subDays(3)->setTime(9, 0), 'location' => 'Siège PSI Bénin, Cotonou — salle de réunion', 'max_score' => 20, 'weight' => 2, 'eliminatory_threshold' => 8, 'position' => 2]);
        $interview = Test::query()->create(['job_posting_id' => $posting->id, 'type' => TestType::Entretien, 'title' => 'Entretien avec le comité', 'scheduled_at' => now()->addDay()->setTime(10, 0), 'location' => 'Siège PSI Bénin, Cotonou', 'max_score' => 20, 'weight' => 3, 'position' => 3]);
        $interview->interviewQuestions()->createMany([
            ['label' => 'Présentez votre parcours et votre motivation pour ce poste.', 'max_score' => 5, 'position' => 0],
            ['label' => 'Décrivez une clôture mensuelle que vous avez menée de bout en bout.', 'max_score' => 5, 'position' => 1],
            ['label' => 'Comment traitez-vous une pièce justificative non conforme ?', 'max_score' => 5, 'position' => 2],
            ['label' => 'Mise en situation : un rapport bailleur est attendu demain et il manque des données.', 'max_score' => 5, 'position' => 3],
        ]);
        $writtenScores = [15.5, 12, 7, 14, 16.5, 11];
        foreach ($shortlisted as $i => $application) {
            $participation = TestParticipation::query()->create(['test_id' => $qcm->id, 'application_id' => $application->id, 'convoked_at' => now()->subDays(8), 'qcm_token' => Str::random(48), 'score' => [15, 20, 10, 15, 20, 5][$i % 6]]);
            $participation->attempt()->create(['started_at' => now()->subDays(6), 'deadline_at' => now()->subDays(6)->addMinutes(20), 'submitted_at' => now()->subDays(6)->addMinutes(mt_rand(8, 19)), 'answers' => [], 'score' => $participation->score]);
            TestParticipation::query()->create(['test_id' => $written->id, 'application_id' => $application->id, 'convoked_at' => now()->subDays(8), 'reminder_sent_at' => now()->subDays(4), 'score' => $writtenScores[$i % 6], 'entered_by' => $this->staff['rh']->id]);
            TestParticipation::query()->create(['test_id' => $interview->id, 'application_id' => $application->id, 'convoked_at' => now()->subDays(2)]);
            $this->move($application, S::Convoque, 'Convocation aux épreuves');
        }
    }

    /** Avis 4 — Délibération : toutes les notes sont saisies, les décisions restent à prendre et le rapport à générer. */
    private function postingDeliberation($departments): void
    {
        $posting = $this->posting([
            'title' => 'Consultant(e) — étude CAP sur le paludisme', 'type' => PostingType::Consultance, 'contract_type' => ContractType::Consultance, 'location' => 'Parakou',
            'summary' => 'Étude sur les connaissances, attitudes et pratiques face au paludisme dans le Borgou (45 jours).',
            'description' => "PSI Bénin recrute un(e) consultant(e) pour conduire une étude CAP.\n\n- Proposer la méthodologie et les outils de collecte\n- Former et superviser les enquêteurs\n- Analyser les données et rédiger le rapport\n- Restituer les résultats aux parties prenantes",
            'settings' => ['poids_preselection' => 40, 'poids_epreuves' => 60],
        ], $departments['Suivi-évaluation et recherche'], PostingStatus::Deliberation, 60, -35);
        $members = $this->committee($posting, ['comite', 'manager', 'comite4']);
        $shortlisted = $this->screen($posting, array_map(fn () => $this->apply($posting, mt_rand(37, 58)), range(1, 10)), $members, $this->grid($posting), [0.88, 0.62, 0.45, 0.78, 0.7, 0.2, 0.66, 0.5, 0.82, 0.38]);
        $this->evaluate($posting, $shortlisted, $members, [[16, 17], [12, 14], [15, 15.5], [7, 16], [14, 13]], daysAgo: 12);
    }

    /** Avis 5 — Terminé : décisions prises, rapport final généré et validé par la DRH, réponses envoyées. */
    private function postingFinished($departments): void
    {
        $posting = $this->posting([
            'title' => 'Logisticien(ne)',
            'summary' => 'Gestion des stocks, des approvisionnements et du parc de véhicules du bureau de Cotonou.',
            'description' => "Le ou la titulaire organise la chaîne d'approvisionnement du bureau.\n\n- Gérer les stocks de produits de santé et de consommables\n- Organiser les livraisons vers les antennes\n- Suivre l'entretien du parc de véhicules\n- Tenir les inventaires",
        ], $departments['Logistique et approvisionnement'], PostingStatus::Deliberation, 95, -70);
        $members = $this->committee($posting, ['comite3', 'comite4', 'comite2']);
        $shortlisted = $this->screen($posting, array_map(fn () => $this->apply($posting, mt_rand(72, 93)), range(1, 12)), $members, $this->grid($posting), [0.8, 0.9, 0.3, 0.68, 0.74, 0.5, 0.62, 0.2, 0.86, 0.42, 0.71, 0.56]);
        $this->evaluate($posting, $shortlisted, $members, [[14, 15], [17, 18], [11, 12], [13, 16], [15, 14], [null, 12], [16, 17]], daysAgo: 40, absentIndex: 5);
        $shortlisted[4]->refresh()->setRelation('posting', $posting);
        $this->machine->transition($shortlisted[4], S::Desiste, null, 'Désistement du candidat', 'Candidat');

        $ranking = app(PostingScoreService::class)->ranking($posting->fresh());
        $decisions = [];
        foreach ($ranking as $row) {
            $decisions[$row['application']->id] = match (true) {
                $row['rank'] === 1 => 'retenu',
                $row['rank'] !== null && $row['rank'] <= 3 => 'reserve',
                default => 'non_retenu',
            };
        }
        app(DecisionService::class)->decide($posting->fresh(), $decisions, $this->staff['rh']);

        $reports = app(ReportService::class);
        $report = $reports->generate($posting->fresh(), "Le comité, réuni au complet, recommande à l'unanimité le recrutement du candidat classé premier.\n\nLes deux candidats suivants sont inscrits sur la liste de réserve, dans l'ordre du classement, pour une durée de douze mois.", $this->staff['rh']);
        Auth::guard('web')->setUser($this->staff['drh']);
        $reports->validate($report, $this->staff['drh'], notifyCandidates: true);
        Auth::guard('web')->setUser($this->staff['rh']);
    }

    /** Test écrit (seuil 8/20) et entretien avec grille, notés pour tous les présélectionnés. */
    private function evaluate(JobPosting $posting, array $shortlisted, array $members, array $scores, int $daysAgo, ?int $absentIndex = null): void
    {
        $written = Test::query()->create(['job_posting_id' => $posting->id, 'type' => TestType::Ecrit, 'title' => 'Test écrit', 'scheduled_at' => now()->subDays($daysAgo)->setTime(9, 0), 'location' => 'Siège PSI Bénin, Cotonou', 'max_score' => 20, 'weight' => 1, 'eliminatory_threshold' => 8, 'position' => 1]);
        $interview = Test::query()->create(['job_posting_id' => $posting->id, 'type' => TestType::Entretien, 'title' => 'Entretien avec le comité', 'scheduled_at' => now()->subDays($daysAgo - 3)->setTime(10, 0), 'location' => 'Siège PSI Bénin, Cotonou', 'max_score' => 20, 'weight' => 2, 'position' => 2]);
        $questions = $interview->interviewQuestions()->createMany([
            ['label' => 'Parcours et motivation', 'max_score' => 5, 'position' => 0], ['label' => 'Compétences techniques', 'max_score' => 10, 'position' => 1], ['label' => 'Mise en situation', 'max_score' => 5, 'position' => 2],
        ]);
        $service = app(TestService::class);

        foreach ($shortlisted as $i => $application) {
            [$w, $target] = $scores[$i % count($scores)];
            TestParticipation::query()->create(['test_id' => $written->id, 'application_id' => $application->id, 'convoked_at' => now()->subDays($daysAgo + 5), 'reminder_sent_at' => now()->subDays($daysAgo + 1), 'score' => $i === $absentIndex ? null : $w, 'absent' => $i === $absentIndex, 'entered_by' => $this->staff['rh']->id]);
            $participation = TestParticipation::query()->create(['test_id' => $interview->id, 'application_id' => $application->id, 'convoked_at' => now()->subDays($daysAgo + 5)]);
            $this->move($application, S::Convoque, 'Convocation aux épreuves');
            foreach ($members as $member) {
                foreach ($questions as $q) {
                    InterviewScore::query()->create(['interview_question_id' => $q->id, 'application_id' => $application->id, 'user_id' => $member->id, 'score' => round(max(0, min(1, $target / 20 + mt_rand(-8, 8) / 100)) * $q->max_score * 2) / 2]);
                }
            }
            $participation->update(['score' => $service->interviewAverage($interview, $application)]);
        }
    }
}
