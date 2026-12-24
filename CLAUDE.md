# Plateforme de recrutement PSI Bénin

Laravel 12, Inertia 2, Vue 3 (TypeScript), Pest 4, MySQL 8, PHP 8.3 ou plus. Tout est en français : interface, messages, commentaires, commits.

À lire avant de toucher aux règles : `docs/REGLES-DE-CALCUL.md` (calculs), `docs/PLAN.md` (statuts et transitions), `docs/BILAN.md` (limites connues). Installation : `README.md`, section 3 pour Windows et WAMP.

## Commandes

| But | Commande |
|---|---|
| Contrôler l'installation | `php artisan recrutement:diagnostic` |
| Démonstration (efface la base) | `php artisan migrate:fresh --seed` |
| Tests | `php artisan test` (SQLite en mémoire, ne touche pas à la base du site) |
| Bout en bout | `npm run e2e` (Playwright, base `psi_recrutement_e2e` rechargée, README section 10) |
| Un seul test | `php artisan test --filter="texte du test"` |
| Compiler l'interface | `npm run build` |
| Développement | `npm run dev` pendant que WAMP sert le site |
| Avant un commit | `vendor/bin/pint`, `npm run format`, `npm run lint:check`, `npm run types:check`, tests |

`resources/js/actions`, `routes` et `wayfinder` sont générés par Wayfinder : ne pas les modifier ni les versionner. Sur un clone neuf : `php artisan wayfinder:generate --with-form`, sinon ESLint signale de fausses erreurs d'ordre d'imports.

## Organisation

- `app/Services` : règles métier. `Scoring/` calcule, `ScoringRules` verrouille les règles, `PostingWorkflow` et `ApplicationStateMachine` gèrent les statuts, `ScreeningService`, `TestService`, `QcmService`, `ReportService` le reste.
- `app/Http/Controllers/Internal` : personnel (`/interne`, garde `web`). `Candidate` et `Publique` : candidats (garde `candidate`) et visiteurs.
- `resources/js/pages/interne`, `candidat`, `public` : écrans. Composants maison dans `resources/js/components/app`.
- `resources/css/theme-psi.css` : couleurs. Vert `#80a312` et orange `#f29400` en décor, `#5a720d` pour les textes et boutons (contraste suffisant).

## Règles à ne pas casser

1. Personnel et candidats sont deux populations séparées : deux tables, deux gardes, jamais de passerelle.
2. Un statut ne change que par les services de workflow, jamais par `update(['status' => …])`. Chaque transition est journalisée.
3. Évaluation à l'aveugle : aucune page ne montre à un membre les notes d'un autre avant la synthèse.
4. Un conflit d'intérêts déclaré retire les notes de l'évaluateur et lui ferme le dossier. Personne ne lève le sien. Aucune réponse n'est cochée d'avance.
5. Les règles de calcul se verrouillent à la première note. Un rapport validé est figé.
6. Les fichiers des candidats sont sur le disque privé, servis après contrôle des droits. Rien sous `public/`.
7. Toute route interne passe par une policy ou une Gate (un test parcourt la table des routes).
8. L'administrateur ne voit aucun dossier de candidat.
9. Les bonnes réponses d'un QCM et les notes ne partent jamais vers le navigateur du candidat.

## Pièges

- **MySQL sous WAMP** : le moteur par défaut est parfois MyISAM. `config/database.php` impose InnoDB ; ne pas l'enlever.
- **Deux `php.ini` sous WAMP** : celui d'Apache (le site) et celui de la ligne de commande (`artisan`, Composer).
- **`php artisan pail`** ne fonctionne pas sous Windows : lire `storage/logs/laravel.log`.
- **E-mails** : `MAIL_MAILER=log` n'envoie rien. Avec `QUEUE_CONNECTION=database`, rien ne part sans `queue:work`.
- **Essais avec un vrai SMTP** : remplir `MAIL_ALWAYS_TO` d'abord (les candidats de démonstration ont des adresses réalistes). `MAIL_SCHEME` vaut `null` (port 587) ou `smtps` (465), jamais `tls`.
- **Portail et espace candidat** : `PublicLayout` pose `.theme-clair`, qui garde le thème clair et le style éditorial (Fraunces, sable, encre) même si l'ordinateur est en mode sombre. Les classes `champ`, `btn-*`, `lien` y sont restylées dans `app.css` ; l'espace interne n'est pas concerné.
- **`.env` modifié** : `php artisan config:clear`. `VITE_APP_NAME` est lu à la compilation : relancer `npm run build`.
- **Content-Security-Policy** (`SecurityHeaders`) : un script extérieur ou écrit dans une page Blade est bloqué par le navigateur.
- **Relations chargées partiellement** : une policy qui lit `status` échoue si la colonne n'est pas dans le `select`.

Tout changement de comportement vient avec un test. Un test ne se désactive pas pour passer au vert.
