<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus as P;
use App\Enums\Role;

it('autorise uniquement les transitions de dossier prévues', function (S $from, array $allowed) {
    foreach (S::cases() as $to) {
        expect($from->canTransitionTo($to))->toBe(in_array($to, $allowed, true), "{$from->value} → {$to->value}");
    }
})->with([
    'reçue' => [S::Recue, [S::EnExamen, S::Ecarte, S::Desiste]],
    'en examen' => [S::EnExamen, [S::Preselectionne, S::Ecarte, S::Desiste]],
    'écarté' => [S::Ecarte, [S::EnExamen]],
    'présélectionné' => [S::Preselectionne, [S::Convoque, S::Retenu, S::Reserve, S::EnExamen, S::NonRetenu, S::Desiste]],
    'convoqué' => [S::Convoque, [S::Retenu, S::Reserve, S::NonRetenu, S::Desiste]],
    'retenu' => [S::Retenu, [S::Reserve, S::NonRetenu, S::Desiste]],
    'réserve' => [S::Reserve, [S::Retenu, S::NonRetenu, S::Desiste]],
    'non retenu' => [S::NonRetenu, [S::Retenu, S::Reserve]],
    'désisté (final)' => [S::Desiste, []],
]);

it('ne permet jamais de rester sur le même statut', function (S $status) {
    expect($status->canTransitionTo($status))->toBeFalse();
})->with(S::cases());

it('exige un motif pour écarter, repêcher ou revenir sur un refus', function () {
    expect(S::Recue->requiresReason(S::Ecarte))->toBeTrue()
        ->and(S::EnExamen->requiresReason(S::Ecarte))->toBeTrue()
        ->and(S::Ecarte->requiresReason(S::EnExamen))->toBeTrue()
        ->and(S::NonRetenu->requiresReason(S::Retenu))->toBeTrue()
        ->and(S::Recue->requiresReason(S::EnExamen))->toBeFalse()
        ->and(S::Convoque->requiresReason(S::Retenu))->toBeFalse();
});

it('reconnaît les statuts de décision', function () {
    expect(S::Retenu->isDecision())->toBeTrue()
        ->and(S::Reserve->isDecision())->toBeTrue()
        ->and(S::NonRetenu->isDecision())->toBeTrue()
        ->and(S::Convoque->isDecision())->toBeFalse()
        ->and(S::Desiste->isDecision())->toBeFalse();
});

it('enchaîne les étapes d\'un avis dans l\'ordre prévu', function () {
    expect(P::Brouillon->canTransitionTo(P::Publie))->toBeTrue()
        ->and(P::Publie->canTransitionTo(P::Cloture))->toBeTrue()
        ->and(P::Cloture->canTransitionTo(P::Preselection))->toBeTrue()
        ->and(P::Preselection->canTransitionTo(P::Epreuves))->toBeTrue()
        ->and(P::Epreuves->canTransitionTo(P::Deliberation))->toBeTrue()
        ->and(P::Deliberation->canTransitionTo(P::Termine))->toBeTrue();
});

it('interdit de sauter des étapes ou de rouvrir un avis terminé', function () {
    expect(P::Brouillon->canTransitionTo(P::Preselection))->toBeFalse()
        ->and(P::Publie->canTransitionTo(P::Termine))->toBeFalse()
        ->and(P::Epreuves->canTransitionTo(P::Termine))->toBeFalse()
        ->and(P::Termine->allowedTransitions())->toBe([])
        ->and(P::Annule->allowedTransitions())->toBe([])
        ->and(P::Termine->isFinal())->toBeTrue();
});

it('fournit des libellés français pour les listes déroulantes', function () {
    expect(Role::options())->toHaveCount(5)
        ->and(Role::Drh->label())->toBe('DRH')
        ->and(S::options()[0])->toBe(['value' => 'recue', 'label' => 'Reçue'])
        ->and(Role::Rh->isHr())->toBeTrue()
        ->and(Role::Drh->isHr())->toBeTrue()
        ->and(Role::Admin->isHr())->toBeFalse();
});
