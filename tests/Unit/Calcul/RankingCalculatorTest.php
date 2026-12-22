<?php

use App\Services\Scoring\RankingCalculator as C;

beforeEach(fn () => $this->c = new C);

/*
|--------------------------------------------------------------------------
| Règle 1 — Critères éliminatoires
|--------------------------------------------------------------------------
*/

it('applique la règle de majorité sur un critère éliminatoire', function (array $votes, string $expected) {
    expect($this->c->eliminatoryOutcome($votes))->toBe($expected);
})->with([
    'aucun vote' => [[], C::EN_ATTENTE],
    'un oui' => [[true], C::CONFORME],
    'un non' => [[false], C::ECARTE],
    'unanimité oui' => [[true, true, true], C::CONFORME],
    'unanimité non' => [[false, false, false], C::ECARTE],
    'majorité non (2 contre 1)' => [[false, true, false], C::ECARTE],
    'majorité oui (2 contre 1)' => [[true, false, true], C::CONFORME],
    'égalité 1-1 : arbitrage, pas écarté' => [[true, false], C::ARBITRAGE],
    'égalité 2-2 : arbitrage, pas écarté' => [[true, false, false, true], C::ARBITRAGE],
    'majorité non (3 contre 2)' => [[false, false, false, true, true], C::ECARTE],
]);

it('écarte le dossier dès qu\'un seul critère éliminatoire est rejeté à la majorité', function () {
    expect($this->c->eliminatoryVerdict(['diplome' => [true, true], 'experience' => [false, false, true]]))->toBe(C::ECARTE);
});

it('signale un arbitrage quand un critère est à égalité et qu\'aucun n\'est rejeté', function () {
    expect($this->c->eliminatoryVerdict(['diplome' => [true, true], 'experience' => [true, false]]))->toBe(C::ARBITRAGE);
});

it('fait primer le rejet sur l\'arbitrage', function () {
    expect($this->c->eliminatoryVerdict(['a' => [true, false], 'b' => [false]]))->toBe(C::ECARTE);
});

it('reste en attente tant qu\'un critère éliminatoire n\'a reçu aucun vote', function () {
    expect($this->c->eliminatoryVerdict(['a' => [true, true], 'b' => []]))->toBe(C::EN_ATTENTE);
});

it('considère conforme un dossier sans critère éliminatoire ou avec tous les critères validés', function () {
    expect($this->c->eliminatoryVerdict([]))->toBe(C::CONFORME)
        ->and($this->c->eliminatoryVerdict(['a' => [true], 'b' => [true, true, false]]))->toBe(C::CONFORME);
});

/*
|--------------------------------------------------------------------------
| Règle 2 — Note de présélection sur 100
|--------------------------------------------------------------------------
*/

it('calcule la présélection : moyenne des évaluateurs, ramenée au barème, pondérée', function () {
    // Expérience /10, poids 2 : moyenne (8+6)/2 = 7 → 70 %. Diplôme /5, poids 1 : moyenne 4 → 80 %.
    // (0,70 × 2 + 0,80 × 1) ÷ 3 × 100 = 73,33
    $score = $this->c->screeningScore([
        ['max' => 10, 'weight' => 2, 'scores' => [8, 6]],
        ['max' => 5, 'weight' => 1, 'scores' => [4, 4]],
    ]);
    expect($score)->toBe(73.33);
});

it('donne 100 pour un dossier parfait et 0 pour un dossier nul', function () {
    expect($this->c->screeningScore([['max' => 20, 'weight' => 3, 'scores' => [20, 20]], ['max' => 5, 'weight' => 1, 'scores' => [5]]]))->toBe(100.0)
        ->and($this->c->screeningScore([['max' => 20, 'weight' => 3, 'scores' => [0, 0]]]))->toBe(0.0);
});

it('ne dépend pas du barème choisi mais de la proportion obtenue', function () {
    $sur10 = $this->c->screeningScore([['max' => 10, 'weight' => 1, 'scores' => [7]]]);
    $sur20 = $this->c->screeningScore([['max' => 20, 'weight' => 1, 'scores' => [14]]]);
    expect($sur10)->toBe(70.0)->and($sur20)->toBe(70.0);
});

it('accepte des évaluateurs en nombre différent selon les critères', function () {
    // Critère A : 3 notes (moyenne 6/10). Critère B : 1 seule note (10/10). Poids égaux → 80.
    expect($this->c->screeningScore([
        ['max' => 10, 'weight' => 1, 'scores' => [4, 6, 8]],
        ['max' => 10, 'weight' => 1, 'scores' => [10]],
    ]))->toBe(80.0);
});

it('respecte les poids décimaux', function () {
    expect($this->c->screeningScore([
        ['max' => 10, 'weight' => 1.5, 'scores' => [10]],
        ['max' => 10, 'weight' => 0.5, 'scores' => [0]],
    ]))->toBe(75.0);
});

it('ne calcule pas la présélection tant qu\'un critère n\'a aucune note', function () {
    expect($this->c->screeningScore([
        ['max' => 10, 'weight' => 1, 'scores' => [8]],
        ['max' => 10, 'weight' => 1, 'scores' => []],
    ]))->toBeNull();
});

it('ne calcule pas la présélection sans critère ou sans poids', function () {
    expect($this->c->screeningScore([]))->toBeNull()
        ->and($this->c->screeningScore([['max' => 10, 'weight' => 0, 'scores' => [5]]]))->toBeNull()
        ->and($this->c->screeningScore([['max' => 0, 'weight' => 1, 'scores' => [5]]]))->toBeNull();
});

it('plafonne une note saisie au-dessus du barème', function () {
    expect($this->c->screeningScore([['max' => 10, 'weight' => 1, 'scores' => [12]]]))->toBe(100.0);
});

it('mesure l\'écart entre évaluateurs en pourcentage du barème', function () {
    expect($this->c->spreadPercent([8, 4, 6], 10))->toBe(40.0)
        ->and($this->c->spreadPercent([15, 12], 20))->toBe(15.0)
        ->and($this->c->spreadPercent([7], 10))->toBe(0.0)
        ->and($this->c->spreadPercent([], 10))->toBe(0.0);
});

it('signale un écart important à partir du seuil (30 % par défaut)', function () {
    expect($this->c->hasDiscrepancy([8, 5], 10, 30))->toBeTrue()   // 30 % : signalé (seuil atteint)
        ->and($this->c->hasDiscrepancy([8, 5.5], 10, 30))->toBeFalse() // 25 %
        ->and($this->c->hasDiscrepancy([2, 9, 5], 10, 30))->toBeTrue()
        ->and($this->c->hasDiscrepancy([9], 10, 30))->toBeFalse();     // un seul évaluateur : pas d'écart
});

/*
|--------------------------------------------------------------------------
| Règle 3 — Note des épreuves sur 100
|--------------------------------------------------------------------------
*/

it('pondère les épreuves', function () {
    // Écrit 12/20 (poids 1) → 60 %. Entretien 16/20 (poids 3) → 80 %. (0,6 + 2,4) ÷ 4 × 100 = 75
    $r = $this->c->testsScore([
        'ecrit' => ['max' => 20, 'weight' => 1, 'score' => 12],
        'entretien' => ['max' => 20, 'weight' => 3, 'score' => 16],
    ]);
    expect($r)->toBe(['score' => 75.0, 'classable' => true, 'complete' => true, 'reasons' => []]);
});

it('ramène des épreuves aux barèmes différents sur une même base', function () {
    $r = $this->c->testsScore([
        ['max' => 40, 'weight' => 1, 'score' => 30],   // 75 %
        ['max' => 10, 'weight' => 1, 'score' => 5],    // 50 %
    ]);
    expect($r['score'])->toBe(62.5);
});

it('compte zéro pour un candidat absent', function () {
    $r = $this->c->testsScore([
        ['max' => 20, 'weight' => 1, 'score' => 18],
        ['max' => 20, 'weight' => 1, 'absent' => true],
    ]);
    expect($r['score'])->toBe(45.0)->and($r['classable'])->toBeTrue()->and($r['complete'])->toBeTrue();
});

it('ignore la note éventuellement saisie quand le candidat est marqué absent', function () {
    $r = $this->c->testsScore([['max' => 20, 'weight' => 1, 'score' => 15, 'absent' => true]]);
    expect($r['score'])->toBe(0.0);
});

it('rend non classable un candidat sous le seuil d\'une épreuve, même avec une bonne moyenne', function () {
    $r = $this->c->testsScore([
        'ecrit' => ['max' => 20, 'weight' => 1, 'threshold' => 10, 'score' => 9.5],
        'entretien' => ['max' => 20, 'weight' => 1, 'score' => 20],
    ]);
    expect($r['score'])->toBe(73.75)->and($r['classable'])->toBeFalse()->and($r['reasons'])->toBe(['ecrit']);
});

it('garde classable un candidat exactement au seuil', function () {
    $r = $this->c->testsScore([['max' => 20, 'weight' => 1, 'threshold' => 10, 'score' => 10]]);
    expect($r['classable'])->toBeTrue()->and($r['score'])->toBe(50.0);
});

it('rend non classable un absent à une épreuve à seuil', function () {
    $r = $this->c->testsScore([
        'ecrit' => ['max' => 20, 'weight' => 1, 'threshold' => 8, 'absent' => true],
        'entretien' => ['max' => 20, 'weight' => 1, 'score' => 14],
    ]);
    expect($r['classable'])->toBeFalse()->and($r['reasons'])->toBe(['ecrit'])->and($r['score'])->toBe(35.0);
});

it('cumule les motifs quand plusieurs seuils ne sont pas atteints', function () {
    $r = $this->c->testsScore([
        'a' => ['max' => 20, 'weight' => 1, 'threshold' => 10, 'score' => 5],
        'b' => ['max' => 20, 'weight' => 1, 'threshold' => 10, 'score' => 4],
    ]);
    expect($r['reasons'])->toBe(['a', 'b']);
});

it('ne calcule pas la note des épreuves tant qu\'une note manque', function () {
    $r = $this->c->testsScore([
        ['max' => 20, 'weight' => 1, 'score' => 12],
        ['max' => 20, 'weight' => 1, 'score' => null],
    ]);
    expect($r['score'])->toBeNull()->and($r['complete'])->toBeFalse()->and($r['classable'])->toBeTrue();
});

it('signale tout de suite un seuil manqué même si d\'autres notes manquent', function () {
    $r = $this->c->testsScore([
        'ecrit' => ['max' => 20, 'weight' => 1, 'threshold' => 10, 'score' => 3],
        'entretien' => ['max' => 20, 'weight' => 1],
    ]);
    expect($r['classable'])->toBeFalse()->and($r['score'])->toBeNull();
});

it('accepte un avis sans épreuve', function () {
    expect($this->c->testsScore([]))->toBe(['score' => null, 'classable' => true, 'complete' => true, 'reasons' => []]);
});

/*
|--------------------------------------------------------------------------
| Règle 4 — Note finale
|--------------------------------------------------------------------------
*/

it('calcule la note finale : présélection × 30 % + épreuves × 70 %', function () {
    expect($this->c->finalScore(80.0, 60.0))->toBe(66.0)       // 24 + 42
        ->and($this->c->finalScore(100.0, 100.0))->toBe(100.0)
        ->and($this->c->finalScore(0.0, 100.0))->toBe(70.0)
        ->and($this->c->finalScore(100.0, 0.0))->toBe(30.0)
        ->and($this->c->finalScore(73.33, 75.0))->toBe(74.5);  // 21,999 + 52,5
});

it('applique des poids paramétrés par avis', function () {
    expect($this->c->finalScore(80.0, 60.0, 50, 50))->toBe(70.0)
        ->and($this->c->finalScore(80.0, 60.0, 40, 60))->toBe(68.0)
        ->and($this->c->finalScore(80.0, 60.0, 0, 100))->toBe(60.0);
});

it('normalise des poids qui ne font pas 100', function () {
    expect($this->c->finalScore(80.0, 60.0, 3, 7))->toBe(66.0);
});

it('n\'a pas de note finale tant qu\'une des deux parties manque', function () {
    expect($this->c->finalScore(null, 60.0))->toBeNull()
        ->and($this->c->finalScore(80.0, null))->toBeNull()
        ->and($this->c->finalScore(null, null))->toBeNull();
});

it('prend la seule partie existante quand l\'avis n\'a pas d\'épreuve ou pas de grille', function () {
    expect($this->c->finalScore(72.5, null, 30, 70, hasScreening: true, hasTests: false))->toBe(72.5)
        ->and($this->c->finalScore(null, 64.0, 30, 70, hasScreening: false, hasTests: true))->toBe(64.0)
        ->and($this->c->finalScore(null, null, 30, 70, hasScreening: false, hasTests: false))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Règle 5 — Classement
|--------------------------------------------------------------------------
*/

it('classe par note finale décroissante', function () {
    expect($this->c->rank(['a' => 60.0, 'b' => 85.5, 'c' => 72.0]))->toBe(['b' => 1, 'c' => 2, 'a' => 3]);
});

it('donne le même rang aux ex aequo et saute le rang suivant', function () {
    expect($this->c->rank(['a' => 80.0, 'b' => 80.0, 'c' => 70.0, 'd' => 90.0]))
        ->toBe(['d' => 1, 'a' => 2, 'b' => 2, 'c' => 4]);
});

it('gère plusieurs groupes d\'ex aequo', function () {
    expect($this->c->rank([1 => 50.0, 2 => 50.0, 3 => 50.0, 4 => 40.0, 5 => 40.0, 6 => 10.0]))
        ->toBe([1 => 1, 2 => 1, 3 => 1, 4 => 4, 5 => 4, 6 => 6]);
});

it('traite comme ex aequo deux notes égales à deux décimales', function () {
    expect($this->c->rank(['a' => 66.004, 'b' => 66.0, 'c' => 66.01]))->toBe(['c' => 1, 'a' => 2, 'b' => 2]);
});

it('ne classe pas les dossiers sans note finale', function () {
    expect($this->c->rank(['a' => 70.0, 'b' => null, 'c' => 55.0]))->toBe(['a' => 1, 'c' => 2])
        ->and($this->c->rank([]))->toBe([])
        ->and($this->c->rank(['x' => null]))->toBe([]);
});

it('classe un candidat à zéro (il a une note) mais pas un candidat sans note', function () {
    expect($this->c->rank(['zero' => 0.0, 'vide' => null, 'bon' => 10.0]))->toBe(['bon' => 1, 'zero' => 2]);
});

/*
|--------------------------------------------------------------------------
| Scénario complet
|--------------------------------------------------------------------------
*/

it('enchaîne les cinq règles sur un cas complet', function () {
    $grille = fn (array $experience, array $diplome) => [
        ['max' => 10, 'weight' => 2, 'scores' => $experience],
        ['max' => 5, 'weight' => 1, 'scores' => $diplome],
    ];
    $epreuves = fn (?float $ecrit, ?float $entretien, bool $absent = false) => [
        'ecrit' => ['max' => 20, 'weight' => 1, 'threshold' => 8, 'score' => $ecrit, 'absent' => $absent],
        'entretien' => ['max' => 20, 'weight' => 2, 'score' => $entretien],
    ];

    $candidats = [
        'Afi' => [$grille([9, 8], [5, 4]), $epreuves(14, 16)],
        'Brice' => [$grille([6, 7], [3, 4]), $epreuves(18, 17)],
        'Carine' => [$grille([10, 10], [5, 5]), $epreuves(7, 19)],      // sous le seuil à l'écrit
        'Dieudonné' => [$grille([9, 8], [5, 4]), $epreuves(14, 16)],    // mêmes notes qu'Afi
        'Eudes' => [$grille([8, 8], [4, 4]), $epreuves(null, 15, true)], // absent à l'écrit (épreuve à seuil)
    ];

    $finals = [];
    $classables = [];
    foreach ($candidats as $nom => [$g, $e]) {
        $tests = $this->c->testsScore($e);
        $classables[$nom] = $tests['classable'];
        $finals[$nom] = $tests['classable'] ? $this->c->finalScore($this->c->screeningScore($g), $tests['score']) : null;
    }

    // Afi : présélection (0,85×2 + 0,9×1)/3 = 86,67 ; épreuves (0,7×1 + 0,8×2)/3 = 76,67 ; finale 26,00 + 53,67 = 79,67
    expect($finals['Afi'])->toBe(79.67)
        // Brice : présélection (0,65×2 + 0,7×1)/3 = 66,67 ; épreuves (0,9×1 + 0,85×2)/3 = 86,67 ; finale 20,00 + 60,67 = 80,67
        ->and($finals['Brice'])->toBe(80.67)
        ->and($classables['Carine'])->toBeFalse()
        ->and($classables['Eudes'])->toBeFalse()
        ->and($this->c->rank($finals))->toBe(['Brice' => 1, 'Afi' => 2, 'Dieudonné' => 2]);
});
