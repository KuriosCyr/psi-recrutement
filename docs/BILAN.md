# Bilan — ce qui est fait, ce qui ne l'est pas, ce qui reste à décider

Ce document ne masque rien. Il est écrit pour que le DRH et le chef de projet sachent exactement où en est la plateforme avant de la mettre entre les mains de vrais candidats.

> **Mise à jour après revue (décembre 2026).** Sept défauts bloquants ont été corrigés : note d'un membre en conflit comptée à l'entretien, rapport périmé validable, règles modifiables après les notes, avis sans épreuve impossible à conclure, pièces ouvertes malgré un conflit, décisions hors délibération, RH évaluateur et gestionnaire du même avis. Quatorze défauts importants l'ont été ensuite : décisions sans notes, entretien incomplet présenté comme complet, note perdue après une absence cochée par erreur, retrait d'un membre qui a noté, QCM modifiable ou accepté après coup, refus devinable par le candidat, adresse d'autrui bloquée, doublons simultanés, DRH validant sa propre demande, avis sans demande validée, PV muet sur les conflits, connexion Microsoft ouverte à toute organisation, intégration continue cassée, failles connues de Fortify. La suite compte désormais 439 tests, verts sur SQLite et sur MySQL 8.0. Se sont ajoutés ensuite : logo et couleurs, pages d'erreur en français, réponses de QCM enregistrées sur le serveur pendant le test, aperçu et envoi d'essai des modèles d'e-mails, état du système pour l'administrateur, politique de sécurité du contenu, redirection des e-mails pendant les essais (`MAIL_ALWAYS_TO`), style éditorial pour le portail et l'espace candidat (qui restent clairs même si l'ordinateur est en mode sombre).

> **Audit du 24 décembre 2026.** Style éditorial étendu à l'espace interne (mode sombre en tons chauds), 163 pages ouvertes dans un navigateur avec les sept rôles : aucune erreur serveur ni JavaScript. Défauts corrigés : avancement du comité affiché « 0 / 0 » une fois la présélection close ; candidat laissé en bas d'un formulaire de candidature refusé, sans voir le résumé des erreurs ; bouton « Supprimer » proposé sur une épreuve déjà notée (le serveur refusait déjà) ; notes et pourcentages avec un point décimal ; adresse e-mail débordant dans la fiche d'un dossier ; filtres tronqués ; codes techniques au lieu de libellés dans le journal d'audit. Les chiffres des sections 1 et 2 et la phrase ci-dessous décrivent la livraison d'origine ; les sections 3 et 5 sont à jour.

## En une phrase

Les neuf modules demandés sont développés et testés (334 tests automatiques, tous verts ; parcours complets rejoués dans un vrai navigateur). **Ce n'est pas pour autant « prêt pour la production » : la plateforme n'a jamais tourné sur MySQL, ni sur WAMP, ni avec un vrai serveur d'e-mails, ni avec un vrai annuaire Microsoft.** Ces quatre vérifications, plus une recette par de vrais utilisateurs RH, sont à faire avant toute ouverture au public.

---

## 1. Ce qui a été vérifié, et comment

| Vérification | Résultat |
|---|---|
| `php artisan test` | **334 tests, 2 509 assertions, 0 échec.** 300 tests Pest écrits pour ce projet, 34 tests hérités du kit de démarrage (connexion, double authentification, réglages) |
| `./vendor/bin/pint --test` | conforme |
| `npm run build` | réussi |
| `npm run types:check` (TypeScript) | 0 erreur |
| `npm run lint:check` (ESLint) et Prettier | 0 erreur |
| Parcours dans un navigateur réel (Chrome, pilotage automatique) | 58 écrans ouverts avec les 5 rôles du personnel, un candidat et un visiteur : 0 erreur JavaScript, 0 erreur serveur |
| Candidature de bout en bout sur écran de téléphone (360 px) | brouillon restauré après rechargement ; **coupure réseau simulée pendant l'envoi du CV** : message clair, formulaire intact, bouton « Réessayer » fonctionnel ; fichier `.exe` refusé avant envoi ; candidature enregistrée ; e-mail mis en file puis réellement émis par `queue:work` ; désistement par lien |
| Évaluation par un membre, QCM chronométré | déclaration de conflits, notation, visionneuse de PDF, QCM corrigé automatiquement : conformes |
| Tâches planifiées | les six commandes s'exécutent sans erreur |

Répartition des 300 tests Pest : règles de calcul (48) ; statuts, machine à états et modèles (49) ; comptes candidats, séparation des deux populations et connexion Microsoft (27) ; demandes et avis (23) ; portail public et alertes (13) ; dépôt de candidature et fichiers (19) ; espace candidat et droits sur les données (12) ; traitement des dossiers (12) ; comité, conflits d'intérêts et évaluation à l'aveugle (29) ; épreuves, entretiens et QCM (27) ; synthèse, décisions et rapport final (20) ; pilotage, administration et anonymisation (21).

## 2. Ce qui est fait

| Module | État | Remarques |
|---|---|---|
| 1. Demande de recrutement | Fait | Brouillon → soumise → validée / rejetée (motif obligatoire), TDR joints, e-mails au DRH et au manager, transformation en avis en un clic |
| 2. Avis et portail public | Fait | Liste, filtres, recherche, pages indexables (titre, description, Open Graph, `JobPosting`, `sitemap.xml`), partage WhatsApp / LinkedIn / copie, PDF, ouverture et clôture automatiques, alertes e-mail avec double confirmation |
| 3. Espace candidat | Fait | Inscription, vérification d'e-mail, mot de passe oublié, profil et pièces réutilisables, candidature **avec ou sans compte**, questions par avis, tableau de bord, désistement, export des données, suppression du compte, consentement horodaté et versionné |
| 4. Traitement des dossiers | Fait | Filtres, recherche, tri, sélection multiple, actions en masse, saisie e-mail/papier avec source tracée, doublons (e-mail ou téléphone, même écrit autrement), visionneuse PDF/images, fichiers privés servis après contrôle des droits, export Excel |
| 5. Comité et présélection | Fait | Président, membres, observateurs ; déclaration de conflit obligatoire et tracée ; grille éliminatoire + notée, verrouillée à la première note ; évaluation à l'aveugle ; écarts signalés ; avancement et relances ; proposition automatique puis validation humaine dossier par dossier |
| 6. Épreuves | Fait | Test écrit, pratique, entretien, QCM ; convocations (gabarit modifiable), rappel la veille, émargement PDF, notes en masse, absences, grille d'entretien par membre avec moyenne, banque de questions et QCM chronométré à tentative unique |
| 7. Synthèse, décision, rapport | Fait | Service de calcul isolé et testé, règles paramétrables par avis, machine à états journalisée, PV PDF versionné et figé, validation DRH qui clôt l'avis, e-mails de réponse, export SIRH JSON (avec pièces) et Excel |
| 8. Pilotage | Fait | Avis par étape, délai moyen, candidatures par avis et par source, taux de femmes par étape, évaluations en retard, export Excel |
| 9. Administration | Fait | Utilisateurs et rôles, modèles d'e-mails, paramètres, journal d'audit filtrable (le détail des recrutements est réservé au DRH), anonymisation planifiée (N mois, 24 par défaut) |

Exigences transverses : policies ou contrôle de rôle sur toutes les routes internes (un test parcourt la table des routes), CSRF, limitation de débit sur l'inscription, la connexion, la candidature et les téléversements, piège à robots, aucun fichier candidat sous `public/`, aucun secret dans le dépôt, en-têtes de sécurité, français partout, logo et couleurs de PSI Bénin.

## 3. Ce qui n'a PAS pu être vérifié

1. **MySQL 8 : vérifié depuis.** La suite complète et la démonstration passent sur MySQL 8.0 sous Linux, et l'intégration continue les rejoue à chaque proposition de modification.
2. **Windows / WAMP : vérifié depuis (23 décembre 2026).** Installation complète rejouée sur Windows 11 avec WampServer (Apache 2.4.58, PHP 8.3.0, MySQL 8.2.0) : dépendances, compilation, démonstration, 439 tests verts, diagnostic sans erreur, site et espace interne servis par l'hôte virtuel `recrutement.local`. Le README (section 3) a été corrigé en conséquence : version de Node, ports MySQL et MariaDB, fichier `hosts` à modifier en administrateur, limites d'envoi réglées dans l'hôte virtuel plutôt que dans le `php.ini` partagé. Ni la file d'attente ni le planificateur n'ont été programmés en tâche Windows.
3. **Envoi d'e-mails réel : vérifié en partie.** Un e-mail d'essai est parti par SMTP (Gmail, port 587) et a été reçu, avec `MAIL_ALWAYS_TO` qui redirige tous les envois vers une seule adresse pendant les essais. Restent à tester : l'envoi depuis la boîte Office 365 de PSI Bénin, la délivrabilité vers des destinataires réels, SPF/DKIM et le classement en indésirables.
4. **Microsoft Entra ID.** Le parcours est testé avec un faux fournisseur (compte existant accepté, compte inconnu ou désactivé refusé). Aucun vrai locataire Microsoft n'a été utilisé.
5. **Charge.** Aucun test de montée en charge (par exemple 500 candidatures le dernier jour).
6. **Vrais téléphones.** La coupure réseau est simulée dans Chrome en format mobile, pas sur un Android réel en 2G/3G.
7. **Lecteurs d'écran.** Libellés, contrastes, navigation au clavier et messages d'erreur annoncés sont en place, mais aucun audit d'accessibilité n'a été mené.

## 4. Poids des pages publiques — objectif tenu seulement avec la compression

| Page | Sans compression | Avec compression gzip |
|---|---|---|
| Liste des avis | 441 Ko | **135 Ko** |
| Détail d'un avis | 437 Ko | **134 Ko** |
| Formulaire de candidature | 450 Ko | **139 Ko** |

(JavaScript + CSS ; il faut ajouter environ 10 Ko pour la page elle-même. Aucune image hormis le logo, 2 Ko. Aucune police téléchargée.)

L'objectif de 300 Ko est **tenu avec la compression, pas sans**. La compression est configurée dans `public/.htaccess` et dans l'exemple Nginx du README, mais elle dépend de modules à activer sur le serveur : **vérifiez-la** (liste de contrôle du README). À partir de la deuxième page, le navigateur a tout en cache et ne télécharge plus que quelques Ko.

Le plancher vient de la pile imposée : Vue + Inertia pèsent à eux seuls 324 Ko (113 Ko compressés) avant le premier mot affiché. Le fichier a été inspecté : il ne contient rien d'autre.

## 5. Limites connues

**Processus**
- Un candidat convoqué qui n'a pas de note à une épreuve n'est pas classé. Si seuls les meilleurs passent l'entretien, les autres doivent recevoir « non retenu » à la main ; la plateforme ne gère pas de « second tour » explicite.
- La grille de présélection est verrouillée à la première note, sans fonction de remise à zéro. Une erreur de grille découverte après coup oblige à intervenir en base.
- La liste de réserve suit le classement ; il n'y a pas de réordonnancement manuel.
- Les candidats écartés à la présélection ne reçoivent leur réponse qu'à la clôture de l'avis, avec les autres.
- Les actions en masse changent un statut ; elles n'envoient pas d'e-mail libre.
- Pas de fil de commentaires sur un dossier, seulement les motifs des changements de statut.
- Les doublons sont cherchés à l'intérieur d'un avis, pas d'un avis à l'autre.

**QCM en ligne**
- Les réponses sont enregistrées sur le serveur au fur et à mesure. Un test jamais envoyé est noté sur ce qui a été enregistré. Sans aucune connexion pendant tout le test, il ne reste que la copie du téléphone, à envoyer avant la fin du temps.
- Le chronomètre et l'envoi automatique ne démarraient qu'après un rechargement de la page : corrigé, vérifié dans un navigateur.
- Aucune surveillance : rien n'empêche de se faire aider. Questions à réponse unique, dans un ordre fixe.

**Données personnelles**
- **Le PV (PDF et instantané) garde les noms de tous les candidats classés, y compris après l'anonymisation de leur dossier.** C'est voulu pour qu'un PV signé reste lisible, mais cela contredit en partie la durée de conservation. À trancher (section 7).
- L'anonymisation efface l'identité, les coordonnées, les réponses et les pièces. Elle garde le genre, les notes et les motifs de statut saisis par le RH : si un motif contient un nom, il reste.
- Le texte « Protection des données » est un brouillon marqué comme tel. Il doit être validé, et la déclaration auprès de l'APDP reste à faire par PSI Bénin.

**Sécurité**
- Pas d'antivirus sur les fichiers déposés. Le type et la taille sont contrôlés et les fichiers ne sont jamais exécutés, mais un PDF piégé peut être ouvert par un RH. Un antivirus sur le serveur (ClamAV) est recommandé.
- Le dépôt provisoire de fichiers est public (limité à 30 par minute et par adresse, 5 Mo, purge à 48 h). Un attaquant patient peut remplir du disque : surveillez l'espace.
- Pas de CAPTCHA : piège à robots et limitation de débit seulement.
- Le lien de suivi sans compte vaut identifiant : quiconque lit le message reçu par le candidat peut voir le statut public et se désister à sa place.
- La politique de sécurité du contenu (CSP) bloque les scripts extérieurs, mais autorise les styles écrits dans la page, dont les composants ont besoin.
- La connexion Microsoft ne redemande pas le second facteur de l'application (elle s'en remet à celui de Microsoft).
- Aucun audit de sécurité externe n'a été réalisé.

**Technique**
- Les fichiers Word ne s'affichent pas dans la visionneuse (téléchargement).
- Les modèles d'e-mails se modifient en texte simple, avec aperçu et envoi d'essai à soi-même.
- Les contrôleurs les plus simples valident avec `$request->validate()` plutôt qu'avec une classe Form Request ; les formulaires importants ont leur classe.
- Tests de bout en bout rejouables (Playwright, `npm run e2e`, README section 10) : parcours de toutes les pages pour les sept rôles, candidature sans compte, circuit d'une demande (manager, DRH, RH), évaluation par un membre du comité. Ils ne tournent pas encore dans l'intégration continue (il y faudrait MySQL et un navigateur) et ne couvrent ni le QCM chronométré, ni les épreuves, ni la validation du rapport final.

## 6. Environnement de construction

- **Packagist n'était pas joignable.** Les 151 dépendances PHP ont été récupérées directement sur GitHub, aux versions que Composer aurait choisies. `composer.lock` a ensuite été réécrit avec les adresses de téléchargement habituelles. Une installation complète à partir de ce fichier (les 151 paquets), sur un clone neuf et en mode source, a réussi, suivie des 334 tests ; seul le mode par défaut (téléchargement d'archives) n'a pas pu être rejoué ici. En cas de souci : supprimez `composer.lock` et lancez `composer update`.
- **`laravel/fortify`** est passé de `~1.36.0` à `^1.45` pour corriger deux failles connues. Le paquet `laravel/passkeys` qu'il installe n'est pas activé.
- Le kit de démarrage utilisé est la dernière version Laravel 12 de `laravel/vue-starter-kit` (la branche principale est passée à Laravel 13 et Inertia 3).
- L'inscription libre du personnel et l'auto-suppression de compte du kit ont été retirées : les comptes du personnel sont créés et désactivés par l'administrateur.

## 7. Décisions à valider par le DRH

Les choix de calcul sont listés dans `docs/REGLES-DE-CALCUL.md` (10 points). S'y ajoutent :

| # | Sujet | Choix actuel | Pourquoi c'est à vous de décider |
|---|---|---|---|
| 1 | Rôle Admin | Gère comptes, paramètres et journal, mais **ne voit aucun dossier candidat** ; dans le journal, le détail des actions de recrutement lui est masqué | Moindre privilège ; mais un admin peut se donner un autre rôle, et c'est tracé |
| 2 | Manager | Ne voit que ses demandes, et les dossiers des avis où il siège au comité | Un manager peut vouloir suivre « son » recrutement sans siéger |
| 3 | Observateur | Voit les dossiers, ne note pas, ne déclare pas de conflit | |
| 4 | Conflit d'intérêts | Personne ne lève son propre conflit, RH et DRH compris ; un autre RH le fait, avec motif | Il faut au moins deux personnes RH/DRH, dont un DRH qui n'évalue pas |
| 5 | Écart important entre évaluateurs | Signalé, ne bloque pas | Voulez-vous une discussion obligatoire avant validation ? |
| 6 | Statut vu par le candidat | « En cours d'examen » jusqu'à la notification finale, même s'il est écarté tôt | Prévenir plus tôt les écartés est plus respectueux, mais fige la décision |
| 7 | Réponses aux candidats | Envoyées à la validation du rapport si le DRH laisse la case cochée ; sur un avis annulé, un RH les envoie depuis la synthèse | Relisez les quatre modèles avant le premier envoi |
| 8 | Durée de conservation | 24 mois à partir de la fin de l'avis (rapport validé ou annulation) ; la liste de réserve est anonymisée aussi | Durée et périmètre à confirmer avec l'APDP |
| 9 | Noms dans le PV | Conservés sans limite | Archive nécessaire ou donnée à purger ? |
| 10 | Suppression de compte par un candidat | Désistement et anonymisation immédiate de ses dossiers ; un dossier « retenu » est conservé | |
| 11 | Genre | Facultatif, « non précisé » accepté, utilisé seulement pour les statistiques | Les taux de femmes sont donc calculés sur des données partielles |
| 12 | Fichiers | PDF, JPG, PNG, Word ; 5 Mo par fichier | 5 Mo coûte cher en données mobiles ; 2 Mo serait plus doux |
| 13 | QCM | Une minute de tolérance après la fin du temps | |
| 14 | Relances | Après 3 jours sans relance | |

## 8. Ce que je contesterais dans le cahier des charges

Vous demandez d'être contredit. Voici les points où le cahier des charges me paraît fragile.

1. **« Prête pour la production » en une seule passe.** Non. Le code est complet et testé, mais une plateforme qui reçoit les pièces d'identité et les diplômes de centaines de personnes ne s'ouvre pas sans essai sur l'infrastructure réelle, recette par ses utilisateurs et regard extérieur sur la sécurité. Le chemin court : un recrutement à blanc, en interne, avec de faux candidats joués par l'équipe.
2. **Neuf modules d'un coup.** Le risque n'est pas technique, il est d'usage : une équipe RH qui découvre en même temps la demande, le comité, l'aveugle, le QCM et le PV en utilisera la moitié et contournera le reste par e-mail. Ouvrez d'abord le portail, la candidature et le traitement des dossiers (modules 2, 3, 4) ; ajoutez le comité au recrutement suivant.
3. **La moyenne cache les désaccords.** Un 9 et un 3 font 6, comme deux 6. L'écart est signalé, mais la règle demandée ne l'oblige pas à être traité. Deux évaluateurs en désaccord franc ne « valent » pas un avis moyen.
4. **Le seuil de présélection à 60 est arbitraire.** Il dépend entièrement de la grille. Avec une grille sévère, vous écartez tout le monde ; avec une grille généreuse, personne. Notez cinq dossiers d'essai avant de l'appliquer — sachant que la grille se verrouille à la première note.
5. **30 / 70 écrase le dossier.** Avec ces poids, 20 points d'écart en présélection se rattrapent avec 9 points aux épreuves. Si c'est voulu, très bien ; sinon la présélection ne sert qu'à filtrer et il serait plus honnête de ne pas la compter dans la note finale.
6. **L'aveugle s'arrête à la porte de la salle.** Chacun note sa grille d'entretien seul dans l'outil, mais les membres ont entendu les mêmes réponses et les réactions des autres. L'indépendance réelle est celle de la présélection, pas celle de l'entretien.
7. **QCM en ligne et connexion chère.** Un test chronométré à tentative unique favorise celui qui a le Wi-Fi d'un bureau sur celui qui a une carte SIM dans un village. Pour un recrutement équitable, faites le QCM sur place.
8. **Postuler sans compte.** Bon pour le volume, mais ces dossiers n'ont pas de parcours structuré : le comité compare des profils détaillés à de simples CV. Attendez-vous aussi à plus de doublons.
9. **Vue + Inertia pour le portail public.** La contrainte coûte 113 Ko compressés avant d'afficher quoi que ce soit. Les mêmes pages publiques en HTML simple pèseraient de l'ordre de 30 Ko (estimation, non mesurée). Si le coût des données pour le candidat est vraiment la priorité, c'est le premier changement à envisager.
10. **Vingt-quatre mois, puis quoi ?** L'anonymisation automatique est en place, mais le PV garde les noms. Tant que ce point n'est pas tranché, la promesse faite aux candidats sur la page de protection des données n'est qu'à moitié tenue.

## 9. Par où commencer

1. Installer sur le serveur cible avec MySQL, charger la démonstration, lancer `php artisan test`.
2. Configurer SMTP, la file d'attente et le planificateur ; s'envoyer une convocation d'essai.
3. Vérifier la compression (section 4).
4. Faire jouer un recrutement à blanc par deux RH, un manager et trois membres de comité.
5. Trancher les décisions des sections 7 et 8, et celles de `REGLES-DE-CALCUL.md`.
6. Confirmer les couleurs avec la charte officielle (elles sont relevées sur le logo) et remplacer le texte de protection des données.
7. Faire relire la sécurité par un tiers avant d'ouvrir le portail.
