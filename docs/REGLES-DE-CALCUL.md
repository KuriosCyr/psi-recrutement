# Règles de calcul — expliquées simplement

Ce document s'adresse au DRH. Il décrit, sans jargon, comment la plateforme passe des notes au classement. Toutes ces règles sont dans un seul fichier de code (`app/Services/Scoring/RankingCalculator.php`), vérifié par 48 tests automatiques.

Les valeurs par défaut (30 %, 70 %, seuil de 60, écart de 30 %) se règlent pour toute l'organisation dans **Administration → Paramètres**, et avis par avis dans la fiche de l'avis.

---

## Règle 1 — Les critères éliminatoires (oui / non)

Chaque évaluateur répond « oui » ou « non » à chaque critère éliminatoire (exemple : « possède le diplôme requis »).

- **Majorité de « non » → le dossier est écarté.**
- **Égalité → le dossier n'est pas écarté.** Il est signalé « arbitrage » : c'est au RH de trancher.
- Majorité de « oui » → le critère est rempli.

| Votes | Résultat |
|---|---|
| oui, oui, non | Rempli |
| non, non, oui | Écarté |
| oui, non | Arbitrage (pas écarté) |

Un seul critère éliminatoire rejeté suffit à écarter le dossier, même si ses autres notes sont excellentes.

## Règle 2 — La note de présélection, sur 100

Pour chaque critère noté :

1. on fait la **moyenne des évaluateurs** ;
2. on la **ramène au barème** (une moyenne de 7 sur 10 vaut 70 %) ;
3. on la **multiplie par le poids** du critère.

On additionne, on divise par le total des poids, on multiplie par 100.

**Exemple.** Deux critères : Expérience (sur 10, poids 2) et Motivation (sur 5, poids 1). Deux évaluateurs.

| Critère | Notes | Moyenne | Part du barème | × poids |
|---|---|---|---|---|
| Expérience /10, poids 2 | 9 et 8 | 8,5 | 85 % | 1,70 |
| Motivation /5, poids 1 | 5 et 4 | 4,5 | 90 % | 0,90 |

Note de présélection = (1,70 + 0,90) ÷ 3 × 100 = **86,67 / 100**.

## Règle 3 — La note des épreuves, sur 100

Même principe : chaque épreuve est ramenée à son barème, puis pondérée.

- **Absent = 0** à l'épreuve.
- **Sous le seuil éliminatoire d'une épreuve = non classable.** Le candidat garde ses notes, mais il n'a ni note finale ni rang. Il apparaît « NC » dans le classement.
- Exactement au seuil = classable.

**Exemple.** Test écrit (sur 20, poids 1, seuil 8) et entretien (sur 20, poids 2).

| Épreuve | Note | Part du barème | × poids |
|---|---|---|---|
| Test écrit | 14 | 70 % | 0,70 |
| Entretien | 16 | 80 % | 1,60 |

Note des épreuves = (0,70 + 1,60) ÷ 3 × 100 = **76,67 / 100**.

**Entretien avec grille.** Chaque membre note chaque question. On additionne les notes de chaque membre, on fait la moyenne des membres, on ramène au barème de l'épreuve.

**QCM en ligne.** Points des bonnes réponses ÷ total des points × barème de l'épreuve. Les réponses sont enregistrées pendant le test : si le temps est dépassé sans envoi, seules comptent celles enregistrées à temps (0 si aucune).

## Règle 4 — La note finale

**Note finale = présélection × 30 % + épreuves × 70 %.**

Avec l'exemple : 86,67 × 0,30 + 76,67 × 0,70 = 26,00 + 53,67 = **79,67 / 100**.

## Règle 5 — Le classement

Les candidats sont rangés de la meilleure note finale à la moins bonne. **Deux candidats à égalité ont le même rang**, et le rang suivant est sauté : 1er, 2e, 2e, 4e.

---

## Un cas complet

Grille : Expérience /10 (poids 2), Motivation /5 (poids 1). Épreuves : écrit /20 (poids 1, seuil 8), entretien /20 (poids 2).

| Candidat | Présélection | Écrit | Entretien | Épreuves | Finale | Rang |
|---|---|---|---|---|---|---|
| Afi | 86,67 | 14 | 16 | 76,67 | **79,67** | 2e |
| Brice | 66,67 | 18 | 17 | 86,67 | **80,67** | 1er |
| Dieudonné | 86,67 | 14 | 16 | 76,67 | **79,67** | 2e (ex aequo) |
| Carine | 100 | **7** | 19 | 75 | — | NC (sous le seuil à l'écrit) |
| Eudes | 80 | **absent** | 15 | 50 | — | NC (absent à une épreuve à seuil) |

Carine a le meilleur dossier et le meilleur entretien, mais 7/20 à l'écrit : elle n'est pas classée. C'est l'effet voulu d'un seuil éliminatoire. **À vous de décider si c'est bien ce que vous voulez pour chaque épreuve.**

---

## Les garde-fous

- **Conflit d'intérêts.** Un membre qui déclare connaître un candidat ne peut pas le noter. S'il avait déjà noté, ses notes sont retirées, la moyenne (présélection et entretien) est recalculée, et il n'ouvre plus les pièces de ce candidat.
- **Évaluation à l'aveugle.** Chaque membre ne voit que ses notes. Seuls le RH et le DRH voient l'ensemble.
- **Écart important.** Si deux évaluateurs divergent d'au moins 30 % du barème sur un critère (par exemple 9/10 et 5/10), la case est signalée. La plateforme ne corrige rien : c'est un signal pour en discuter.
- **Proposition, pas décision.** La plateforme propose « présélectionner » (note ≥ 60) ou « écarter ». Rien ne change tant que le RH n'a pas validé, dossier par dossier.
- **Pas de proposition sur des notes partielles.** Tant qu'un membre attendu n'a pas noté un dossier, la note affichée est provisoire et la plateforme ne propose rien. Décider quand même exige un motif, gardé dans l'historique. Si personne n'a noté, la présélection est impossible.
- **Entretien incomplet.** Si une partie du jury seulement a rempli la grille, la synthèse et le PV l'indiquent (« 1 évaluateur sur 3 »). Cela ne bloque pas la décision.
- **QCM.** Une question ne change plus dès qu'un candidat a commencé un test qui la contient. La délibération ne s'ouvre pas pendant qu'un candidat compose.
- **Demande et publication.** Un DRH ne valide pas sa propre demande. Un avis sans demande validée ne peut être publié que par le DRH, et le PV le mentionne.
- **Conflits au PV.** Le PV liste les conflits déclarés ou levés, sans le commentaire du membre, et signale un RH entré au jury après les premières notes.
- **RH ou évaluateur, pas les deux.** Un RH ou un DRH qui note les candidats d'un avis, ou qui a un conflit d'intérêts en cours sur l'un d'eux, ne gère plus cet avis : un collègue prend le relais. Comme observateur, il garde la gestion. Il doit toujours rester un DRH libre pour valider le rapport.
- **Grille verrouillée.** Dès la première note saisie, la grille de présélection ne peut plus changer.
- **Règles figées.** Dès la première note, les poids et seuils de l'avis sont figés, et les paramètres généraux n'ont plus d'effet sur lui. Dès la première note d'épreuve, les barèmes, poids et seuils des épreuves le sont aussi. Seul le DRH peut les corriger, avec un motif, et le journal d'audit garde les valeurs avant et après.
- **Décision au bon moment.** « Retenu » et « liste de réserve » ne sont possibles qu'en délibération.
- **Rapport à jour.** Si une note, une règle ou le comité change après la génération du rapport, le DRH ne peut plus le valider : il faut en générer une nouvelle version.
- **Classement figé.** Chaque version du rapport final garde le classement tel qu'il était à sa génération.

---

## Les choix à valider par le DRH

Le cahier des charges ne tranchait pas ces points. Un choix raisonnable a été fait ; il est facile à changer.

| # | Question | Choix actuel |
|---|---|---|
| 1 | Ex aequo : 1, 2, 2, **4** ou 1, 2, 2, **3** ? | 1, 2, 2, 4 (le rang suivant est sauté) |
| 2 | À quelle précision deux notes sont-elles « égales » ? | À deux décimales (79,67 = 79,67) |
| 3 | Absent à une épreuve **sans** seuil | Compte 0, mais le candidat reste classé |
| 4 | Une note d'épreuve manque (ni note ni absence saisie) | Pas de note finale, pas de rang, tant que ce n'est pas complété |
| 5 | Avis sans aucune épreuve | La note finale est la note de présélection ; les présélectionnés peuvent être retenus directement |
| 6 | Un seul évaluateur a noté un critère | Sa note sert de moyenne ; mais aucune proposition n'est faite tant que tous les membres attendus n'ont pas noté |
| 7 | Écart important entre évaluateurs | Signalé, sans bloquer la validation |
| 8 | Liste de réserve | Classée automatiquement dans l'ordre du classement final ; les ex aequo sont départagés par ordre alphabétique — **à revoir si vous voulez un autre critère** |
| 9 | Les deux poids (présélection, épreuves) | Doivent faire 100 % ; si un seul est saisi, l'autre est son complément |
| 10 | Candidat non classable (sous un seuil) | Peut quand même recevoir une décision manuelle (le RH garde la main), mais apparaît « NC » dans le rapport |
