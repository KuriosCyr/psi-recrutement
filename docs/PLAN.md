# Plan de réalisation — Plateforme de recrutement PSI Bénin

Ce document est écrit **avant** le code. Il fixe le modèle de données, la machine à états, la liste des écrans et l'ordre de réalisation. Les écarts constatés à la fin sont listés dans `docs/BILAN.md`.

## 1. Principes d'architecture

- **Deux populations étanches.** Le personnel est dans la table `users` (guard `web`, connexion e-mail/mot de passe ou Microsoft Entra ID). Les candidats sont dans la table `candidates` (guard `candidate`). Aucune route interne n'accepte le guard `candidate`, et inversement.
- **Contrôleurs minces.** La logique métier est dans `app/Services` et `app/Actions`, les valeurs fermées dans `app/Enums`, la validation dans des Form Requests, les droits dans des Policies.
- **Calculs purs.** Toutes les règles de notation sont dans `App\Services\Scoring\RankingCalculator`, une classe sans base de données, testée unitairement. `PostingScoreService` se contente de charger les données et de l'appeler.
- **Machine à états.** Un dossier ne change de statut que par `ApplicationStateMachine::transition()`, qui refuse les transitions non prévues et écrit le journal (qui, quand, motif).
- **Fichiers privés.** Tous les fichiers (CV, pièces, TDR, PV) sont sur le disque `local` (privé). Ils ne sortent que par un contrôleur qui vérifie les droits.
- **E-mails en file d'attente.** Un seul Mailable (`TemplateMail`) alimenté par des gabarits modifiables en base. Driver de queue : `database`.
- **Portail public léger.** Pages publiques sans la barre latérale ni les composants lourds, police système, balises SEO rendues côté serveur.

## 2. Modèle de données

### Personnes
| Table | Contenu | Relations |
|---|---|---|
| `users` | Personnel : nom, e-mail, rôle (`admin`, `drh`, `rh`, `manager`, `comite`), département, `microsoft_id`, actif | appartient à `departments` |
| `departments` | Départements / services | |
| `candidates` | Comptes candidats : identité, coordonnées, genre, consentement horodaté, e-mail vérifié | a plusieurs diplômes, expériences, langues, documents, candidatures |
| `candidate_educations`, `candidate_experiences`, `candidate_languages` | Profil réutilisable | appartiennent à `candidates` |
| `documents` | Fichier stocké une fois (CV, diplôme…) | appartient à un candidat (ou à aucun si dépôt sans compte) ; rattaché aux candidatures par `application_document` |
| `temp_uploads` | Fichiers téléversés avant l'envoi du formulaire (reprise possible) | purgés par tâche planifiée |

### Besoin et avis
| Table | Contenu | Relations |
|---|---|---|
| `recruitment_requests` | Demande : poste, justification, ligne budgétaire, contrat, nombre de postes, date souhaitée, TDR, statut, décision | manager (`users`), département, décideur |
| `job_postings` | Avis : référence, slug, type (offre, consultance, stage), contrat, lieu, texte, dates d'ouverture/clôture, étape, paramètres de calcul (`settings`), verrou de grille | issu d'une demande ; a questions, dossiers, comité, grille, épreuves, rapports |
| `posting_questions` | Questions propres à l'avis (texte, choix, oui/non, fichier) | appartient à un avis |
| `job_alerts` | Abonnements e-mail par catégorie (type d'avis, département), double confirmation | |

### Candidatures
| Table | Contenu | Relations |
|---|---|---|
| `applications` | Dossier : identité figée au dépôt, source (en ligne, e-mail, papier), statut interne, rang de réserve, consentement, jeton de suivi, anonymisation | avis, candidat (facultatif), saisi par (`users`) |
| `application_document` | Pièces rattachées au dossier | |
| `application_answers` | Réponses aux questions de l'avis | question, document éventuel |
| `application_status_logs` | Journal des changements de statut : de, vers, qui, quand, motif | |

### Comité et présélection
| Table | Contenu |
|---|---|
| `committee_members` | Membre × avis, rôle (président, membre, observateur) |
| `conflict_declarations` | Déclaration membre × dossier : conflit oui/non, commentaire, date |
| `screening_criteria` | Grille : critère éliminatoire (oui/non) ou noté (barème, poids), consigne |
| `screening_scores` | Note d'un membre sur un critère d'un dossier |

### Épreuves
| Table | Contenu |
|---|---|
| `tests` | Épreuve : type (écrit, pratique, entretien, QCM), date, lieu/visio, barème, poids, seuil éliminatoire, durée |
| `test_participations` | Dossier × épreuve : convocation, rappel, absence, note, jeton QCM |
| `interview_questions`, `interview_scores` | Grille d'entretien : questions et notes par membre |
| `qcm_questions`, `qcm_question_test`, `qcm_attempts` | Banque de questions, sélection par épreuve, tentative unique chronométrée |

### Décision, administration
| Table | Contenu |
|---|---|
| `final_reports` | PV versionné : recommandation, instantané figé du classement (JSON), PDF, validation DRH |
| `email_templates` | Gabarits modifiables (clé, objet, corps, variables) |
| `settings` | Paramètres (poids par défaut, seuils, durée de conservation) |
| `audit_logs` | Journal d'audit : acteur, action, objet, description, détails, IP, date |

## 3. Machines à états

### Demande de recrutement
`brouillon → soumise → validée | rejetée` (rejet avec motif obligatoire). Une demande validée crée un avis en brouillon.

### Avis (étapes)
`brouillon → publié → clôturé → présélection → épreuves → délibération → terminé`, plus `annulé` depuis toute étape avant `terminé`. La clôture est automatique à l'échéance. Le passage à `terminé` se fait uniquement par la validation du rapport final par le DRH.

### Dossier de candidature (statut interne)
| De | Vers autorisés |
|---|---|
| `recue` | `en_examen`, `ecarte`, `desiste` |
| `en_examen` | `preselectionne`, `ecarte`, `desiste` |
| `ecarte` | `en_examen` (repêchage, motif obligatoire) |
| `preselectionne` | `convoque`, `en_examen`, `non_retenu`, `desiste` |
| `convoque` | `retenu`, `reserve`, `non_retenu`, `desiste` |
| `retenu` | `reserve`, `non_retenu`, `desiste` |
| `reserve` | `retenu`, `non_retenu`, `desiste` |
| `non_retenu` | `retenu`, `reserve` |
| `desiste` | aucun (état final) |

Statut **public** (seul visible du candidat) : `recue` → « Reçue » ; `en_examen`, `preselectionne`, et tout statut de décision non encore notifié → « En cours d'examen » ; `convoque` → « Convoqué » ; décision notifiée, avis terminé ou désistement → « Clos ».

Après validation du rapport final, plus aucune transition n'est possible sur l'avis.

## 4. Règles de calcul (résumé, détail dans `docs/REGLES-DE-CALCUL.md`)

1. Critère éliminatoire : écarté si majorité de « non » ; égalité = arbitrage signalé.
2. Présélection /100 : moyenne des évaluateurs par critère ÷ barème × poids.
3. Épreuves /100 : pondérées ; absent = 0 ; sous le seuil = non classable.
4. Note finale = présélection × 30 % + épreuves × 70 % (paramétrable par avis).
5. Ex aequo = même rang.

## 5. Écrans

### Portail public et espace candidat (mise en page légère)
1. Liste des avis (filtres, recherche, abonnement aux alertes)
2. Détail d'un avis (partage, PDF, données structurées)
3. Formulaire de candidature (avec ou sans compte) + confirmation
4. Suivi d'un dossier par lien personnel (sans compte) et désistement
5. Inscription, connexion, vérification d'e-mail, mot de passe oublié / réinitialisation
6. Tableau de bord candidat (candidatures, statuts publics, convocations)
7. Profil (identité, diplômes, expériences, langues, documents)
8. Mes données (export, suppression du compte)
9. Passage d'un QCM en ligne

### Espace interne
10. Tableau de bord (pilotage RH, mes demandes, mes comités)
11. Demandes : liste, formulaire, détail (soumettre, valider, rejeter, transformer en avis)
12. Avis : liste, formulaire (avec questions), fiche (étapes, actions)
13. Dossiers d'un avis : liste (filtres, tri, actions en masse), fiche (visionneuse, historique, doublons), saisie manuelle
14. Comité et grille de présélection
15. Mes évaluations : conflits d'intérêts, notation d'un dossier
16. Synthèse de présélection (ensemble des notes, écarts, avancement, relances, validation de la liste)
17. Épreuves : liste, fiche (convocations, notes en masse, émargement), grille d'entretien, sélection QCM
18. Banque de questions QCM
19. Synthèse finale : classement, décisions, notifications, export SIRH
20. Rapports finaux : génération, versions, validation DRH
21. Administration : utilisateurs, gabarits d'e-mails, paramètres, journal d'audit
22. Connexion du personnel (mot de passe ou Microsoft), réglages du compte

## 6. Tâches planifiées

| Commande | Fréquence | Rôle |
|---|---|---|
| `recrutement:cloturer-avis` | toutes les heures | clôt les avis dont la date limite est passée |
| `recrutement:envoyer-alertes` | toutes les heures | envoie les nouveaux avis aux abonnés |
| `recrutement:rappels-convocations` | chaque jour 8 h | rappel la veille d'une épreuve |
| `recrutement:relancer-evaluateurs` | chaque jour 9 h | relance les membres en retard |
| `recrutement:anonymiser` | chaque nuit | anonymise les dossiers non retenus après N mois |
| `recrutement:purger-televersements` | chaque nuit | supprime les fichiers temporaires de plus de 48 h |

## 7. Ordre de réalisation (un commit par phase)

0. Socle : kit Laravel 12 / Vue, dépendances.
1. Fondations : ce plan, migrations, enums, modèles, rôles, deux guards, audit, gabarits, paramètres, français.
2. Demandes de recrutement et avis (interne), portail public, SEO, PDF, alertes.
3. Espace candidat, candidature avec et sans compte, dépôt de fichiers.
4. Traitement des dossiers : liste, saisie manuelle, doublons, visionneuse, machine à états.
5. Comité, conflits d'intérêts, grille, évaluation à l'aveugle, présélection.
6. Épreuves, convocations, notes, entretien, QCM.
7. Service de calcul, synthèse, décisions, rapport final, notifications, export SIRH.
8. Pilotage, administration, tâches planifiées, anonymisation.
9. Données de démonstration, documentation, vérification finale, archive.

À la fin de chaque phase : `php artisan test`, `./vendor/bin/pint`, `npm run build`.

## 8. Après réalisation

Le plan a été suivi dans cet ordre. Les écarts et les limites sont décrits dans `docs/BILAN.md`. Trois ajouts par rapport au plan initial :

- une page de **suivi par lien personnel** pour les candidats sans compte (statut public, convocations, désistement) ;
- un **dépôt provisoire des fichiers** avant l'envoi du formulaire, pour résister aux coupures de connexion ;
- la règle « **pas de proposition de présélection tant que tous les évaluateurs attendus n'ont pas noté** ».
