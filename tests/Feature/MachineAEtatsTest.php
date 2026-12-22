<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Exceptions\InvalidTransitionException;
use App\Models\AuditLog;
use App\Services\ApplicationStateMachine;

beforeEach(fn () => $this->machine = app(ApplicationStateMachine::class));

it('applique une transition autorisée et la journalise (qui, quand, motif)', function () {
    $user = rh();
    $application = dossier(avis(PostingStatus::Preselection), S::Recue);

    $this->machine->transition($application, S::Ecarte, $user, 'Diplôme requis absent');

    $log = $application->statusLogs()->first();
    expect($application->fresh()->status)->toBe(S::Ecarte)
        ->and($log->from_status)->toBe('recue')
        ->and($log->to_status)->toBe('ecarte')
        ->and($log->user_id)->toBe($user->id)
        ->and($log->reason)->toBe('Diplôme requis absent')
        ->and($log->created_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'dossier.statut')->count())->toBe(1);
});

it('refuse une transition non prévue', function () {
    $application = dossier(avis(), S::Recue);

    expect(fn () => $this->machine->transition($application, S::Retenu, rh()))
        ->toThrow(InvalidTransitionException::class);
    expect($application->fresh()->status)->toBe(S::Recue)
        ->and($application->statusLogs()->count())->toBe(0);
});

it('refuse d\'écarter un dossier sans motif', function () {
    $application = dossier(avis(), S::EnExamen);

    expect(fn () => $this->machine->transition($application, S::Ecarte, rh(), '  '))
        ->toThrow(InvalidTransitionException::class, 'motif');
});

it('ne permet plus aucun changement une fois le candidat désisté', function () {
    $application = dossier(avis(), S::Desiste);

    foreach ([S::Recue, S::EnExamen, S::Retenu] as $to) {
        expect(fn () => $this->machine->transition($application, $to, rh(), 'motif'))->toThrow(InvalidTransitionException::class);
    }
});

it('fige les dossiers quand l\'avis est terminé', function () {
    $application = dossier(avis(PostingStatus::Termine), S::Reserve);

    expect(fn () => $this->machine->transition($application, S::Retenu, drh()))
        ->toThrow(InvalidTransitionException::class, 'clos');
});

it('horodate la décision et le désistement', function () {
    $posting = avis(PostingStatus::Deliberation);
    $retenu = $this->machine->transition(dossier($posting, S::Convoque), S::Retenu, rh());
    $desiste = $this->machine->transition(dossier($posting, S::Convoque), S::Desiste, null, null, 'Candidat');

    expect($retenu->decided_at)->not->toBeNull()
        ->and($desiste->withdrawn_at)->not->toBeNull()
        ->and($desiste->statusLogs()->first()->actor)->toBe('Candidat');
});

it('efface le rang de réserve quand le dossier quitte la liste de réserve', function () {
    $application = dossier(avis(PostingStatus::Deliberation), S::Reserve, ['reserve_rank' => 2]);

    expect($this->machine->transition($application, S::Retenu, rh())->reserve_rank)->toBeNull();
});
