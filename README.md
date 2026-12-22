# Plateforme de recrutement — PSI Bénin

Application web de gestion complète du recrutement : de la demande du manager au procès-verbal validé par le DRH, avec un portail public pour les candidats.

- **Portail public** (mobile d'abord) : avis de recrutement, candidature avec ou sans compte, suivi, alertes e-mail.
- **Espace candidat** : profil réutilisable, pièces, candidatures, convocations, droits sur les données.
- **Espace interne** (`/interne`) : demandes, avis, dossiers, comité, présélection à l'aveugle, épreuves, QCM, classement, rapport final, pilotage, administration.

> **Avant toute mise en ligne, lisez [`docs/BILAN.md`](docs/BILAN.md).** Il dit ce qui est fait, ce qui ne l'est pas, ce qui n'a pas pu être vérifié, et les décisions que le DRH doit prendre.

| Document | Contenu |
|---|---|
| [`docs/PLAN.md`](docs/PLAN.md) | Modèle de données, machines à états, écrans, ordre de réalisation |
| [`docs/REGLES-DE-CALCUL.md`](docs/REGLES-DE-CALCUL.md) | Les règles de notation expliquées simplement, avec exemples |
| [`docs/BILAN.md`](docs/BILAN.md) | Bilan honnête, limites connues, décisions à valider |

## Technique

Laravel 12 · PHP 8.3 · MySQL 8 (SQLite pour les tests) · Inertia 2 · Vue 3 · TypeScript · Tailwind 4 · composants shadcn-vue · Pest · Pint · file d'attente `database` · dompdf · PhpSpreadsheet · Socialite (Microsoft Entra ID). Sans Docker.

---

## 1. Prérequis

| Outil | Version | Remarque |
|---|---|---|
| PHP | 8.3 ou plus | extensions : `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `intl`, `dom`, `xml`, `ctype` |
| Composer | 2.x | |
| Node.js | 20 ou plus (22 recommandé) | uniquement pour compiler l'interface |
| MySQL | 8.x | une base vide et un utilisateur dédié |
| Serveur web | Apache (WAMP) ou Nginx | la racine du site doit pointer sur le dossier `public/` |

## 2. Installation sous Linux

```bash
# 1. Récupérer le code (décompressez l'archive, ou clonez le dépôt)
cd /var/www && unzip psi-recrutement.zip && cd psi-recrutement

# 2. Dépendances PHP et interface
composer install --no-dev --optimize-autoloader     # en développement : composer install
npm ci && npm run build

# 3. Configuration
cp .env.example .env
php artisan key:generate
nano .env            # APP_URL, DB_*, MAIL_*, MICROSOFT_* (voir plus bas)

# 4. Base de données
mysql -u root -p -e "CREATE DATABASE psi_recrutement CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate --force

# 5a. Démonstration (données fictives, section 4 ; refusée si APP_ENV=production)
php artisan db:seed --force
# 5b. OU mise en service réelle (aucune donnée fictive, crée le premier administrateur)
php artisan db:seed --class=InitialSeeder --force

# 6. Droits d'écriture pour le serveur web
chown -R www-data:www-data storage bootstrap/cache
```

Exemple de configuration **Nginx** (compression et cache inclus, importants sur connexion lente) :

```nginx
server {
    server_name recrutement.example.org;
    root /var/www/psi-recrutement/public;
    index index.php;
    client_max_body_size 12m;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml text/plain application/xml;

    location /build/assets/ { expires 1y; add_header Cache-Control "public, immutable"; }
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ { include fastcgi_params; fastcgi_pass unix:/run/php/php8.3-fpm.sock; fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name; }
    location ~ /\.(?!well-known) { deny all; }
}
```

## 3. Installation sous Windows (WAMP)

1. **WampServer 3.3 ou plus**, avec PHP 8.3 sélectionné (icône WAMP → PHP → Version) et MySQL 8.
2. **Extensions PHP** (icône WAMP → PHP → Extensions PHP) : cochez `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `intl`. Faites de même pour le PHP en ligne de commande (`php.ini` du dossier `bin\php\php8.3.x`).
3. **Modules Apache** (icône WAMP → Apache → Modules Apache) : cochez `rewrite_module`, `deflate_module`, `headers_module`, `expires_module`. Les deux derniers et `deflate` servent à la compression et au cache.
4. Installez **Composer** (getcomposer.org, installeur Windows) et **Node.js LTS**.
5. Décompressez l'archive dans `C:\wamp64\www\psi-recrutement`.
6. Créez un **hôte virtuel** (page d'accueil de WAMP → « Ajouter un Virtual Host ») : nom `recrutement.local`, chemin `C:/wamp64/www/psi-recrutement/public`. Redémarrez les services, y compris le DNS.
7. Dans phpMyAdmin, créez la base `psi_recrutement` (interclassement `utf8mb4_unicode_ci`).
8. Dans une invite de commandes :

```bat
cd C:\wamp64\www\psi-recrutement
composer install
npm ci
npm run build
copy .env.example .env
php artisan key:generate
```

9. Ouvrez `.env` : `APP_URL=http://recrutement.local`, `DB_DATABASE=psi_recrutement`, `DB_USERNAME=root`, `DB_PASSWORD=` (ou votre compte dédié).
10. Puis :

```bat
php artisan migrate
php artisan db:seed
```

11. Ouvrez `http://recrutement.local`. L'espace interne est à `http://recrutement.local/interne`.

> Dans `php.ini`, vérifiez `upload_max_filesize = 10M` et `post_max_size = 12M` (les pièces des candidats sont limitées à 5 Mo par défaut, les termes de référence à 10 Mo).

## 4. Comptes de démonstration

Créés par `php artisan db:seed`. Le mot de passe, commun à tous, s'affiche à la fin de la commande :

- `APP_ENV=local` : **`password`** ;
- autre valeur (par exemple `staging`, pour une démonstration en ligne) : mot de passe tiré au hasard ;
- `APP_ENV=production` : la démonstration est refusée, et `db:seed` lance la mise en service réelle.

Sur un serveur accessible en ligne, ne laissez donc jamais `APP_ENV=local`.

| Rôle | Adresse | Où se connecter |
|---|---|---|
| Administrateur | `admin@psi-benin.test` | `/interne/login` |
| DRH | `drh@psi-benin.test` | `/interne/login` |
| RH | `rh@psi-benin.test` (et `rh2@`) | `/interne/login` |
| Manager | `manager@psi-benin.test` (et `manager2@`) | `/interne/login` |
| Membre de comité | `comite@psi-benin.test` (et `comite2@`, `comite3@`, `comite4@`) | `/interne/login` |
| Candidat | `candidat@exemple.bj` | `/candidat/connexion` |

Le jeu de démonstration contient 5 avis à des étapes différentes (publié, présélection en cours, épreuves, délibération, terminé avec rapport validé), un stage ouvert, 60 candidats fictifs, des comités, des notes, des épreuves, un QCM et un PV. Tous les noms, numéros et adresses sont inventés.

Pour suivre un recrutement de bout en bout : connectez-vous en `rh@`, ouvrez **Avis de recrutement**, puis parcourez les onglets de chaque avis. `manager@` et `comite@` siègent dans des comités (menu **Mes évaluations**).

## 5. File d'attente (e-mails)

Tous les e-mails passent par la file d'attente `database`. **Sans processus qui la traite, aucun e-mail ne part.**

**Linux** — avec Supervisor (`/etc/supervisor/conf.d/psi-recrutement.conf`) :

```ini
[program:psi-recrutement-queue]
command=php /var/www/psi-recrutement/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stdout_logfile=/var/www/psi-recrutement/storage/logs/queue.log
```

**Windows / WAMP** — le plus simple est une tâche planifiée Windows, toutes les minutes :

```
Programme : C:\wamp64\bin\php\php8.3.x\php.exe
Arguments : artisan queue:work --stop-when-empty --tries=3
Démarrer dans : C:\wamp64\www\psi-recrutement
```

Après une mise à jour du code : `php artisan queue:restart`.

## 6. Planificateur (tâches automatiques)

Une seule ligne à programmer ; Laravel répartit ensuite les tâches.

**Linux** (`crontab -e -u www-data`) :

```
* * * * * cd /var/www/psi-recrutement && php artisan schedule:run >> /dev/null 2>&1
```

**Windows** : tâche planifiée répétée toutes les minutes, programme `php.exe`, arguments `artisan schedule:run`, démarrer dans le dossier du projet.

| Commande | Quand | Rôle |
|---|---|---|
| `recrutement:cloturer-avis` | chaque heure | clôt les avis dont la date limite est passée |
| `recrutement:envoyer-alertes` | chaque heure | envoie les nouveaux avis aux abonnés |
| `recrutement:rappels-convocations` | 8 h | rappel la veille d'une épreuve ; clôt les QCM abandonnés |
| `recrutement:relancer-evaluateurs` | 9 h | relance les membres de comité en retard |
| `recrutement:anonymiser` | 2 h | anonymise les dossiers non retenus après N mois (24 par défaut) |
| `recrutement:purger-televersements` | 3 h | supprime les fichiers provisoires de plus de 48 h |

`php artisan schedule:list` affiche le calendrier. Chaque commande peut se lancer à la main.

## 7. Connexion Microsoft (Entra ID)

Le personnel peut se connecter avec son compte Microsoft, en plus de l'e-mail et du mot de passe. **Aucun compte n'est créé automatiquement** : l'adresse Microsoft doit correspondre à un compte actif créé par l'administrateur.

1. Portail Azure → **Microsoft Entra ID → Inscriptions d'applications → Nouvelle inscription**.
2. Type de compte : « Comptes de cet annuaire d'organisation uniquement ».
3. URI de redirection (plateforme **Web**) : `https://VOTRE-DOMAINE/interne/auth/microsoft/retour`.
4. **Certificats et secrets → Nouveau secret client** : copiez la *valeur* du secret.
5. **Autorisations d'API** : `User.Read` (délégué) suffit.
6. Dans `.env` :

```
MICROSOFT_CLIENT_ID=<ID d'application (client)>
MICROSOFT_CLIENT_SECRET=<valeur du secret>
MICROSOFT_TENANT_ID=<ID de l'annuaire (locataire)>
MICROSOFT_REDIRECT_URI="${APP_URL}/interne/auth/microsoft/retour"
```

7. `php artisan config:clear`, puis testez le bouton « Se connecter avec Microsoft ».

L'ID du locataire est obligatoire : s'il est vide ou vaut `common`, `organizations` ou `consumers`, le bouton est masqué et la connexion Microsoft refusée. Avec lui, seuls les comptes de votre organisation sont acceptés par Microsoft. Le secret a une date d'expiration : notez-la.

## 8. Mise en production — liste de contrôle

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en **https**, `SESSION_SECURE_COOKIE=true`
- [ ] `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- [ ] `MAIL_MAILER=smtp` configuré et testé (un e-mail réel reçu)
- [ ] File d'attente et planificateur en service (sections 5 et 6)
- [ ] `php artisan db:seed --class=InitialSeeder` (et **pas** le jeu de démonstration)
- [ ] Couleurs confirmées avec la charte officielle (section 9), texte « Protection des données » validé
- [ ] Sauvegarde quotidienne de la base **et** du dossier `storage/app/private` (pièces des candidats, PV)
- [ ] Compression active (vérifier l'en-tête `Content-Encoding: gzip` sur les fichiers `.js`)
- [ ] Points ouverts de `docs/BILAN.md` traités

## 9. Logo et couleurs

- **Logo** : logo PSI Bénin en place. Trois fichiers dans `public/images/` : `logo.png` (site), `logo-fond-blanc.png` (PDF, e-mails, moteurs de recherche) et `logo-partage.png` (aperçu WhatsApp et LinkedIn, 1200 × 630). Les icônes d'onglet sont `public/favicon.ico` et `public/apple-touch-icon.png`.
- **Couleurs** : `resources/css/theme-psi.css` pour le site (puis `npm run build`), `resources/views/pdf/base.blade.php` pour les PDF, `resources/views/vendor/mail/html/themes/psi.css` pour les e-mails. Elles sont relevées sur le logo : à confirmer avec la charte officielle.

## 10. Qualité

```bash
php artisan test          # tests Pest (calculs, états, droits, dépôt, conflits, aveugle, e-mails, PDF, exports)
./vendor/bin/pint         # style PHP
npm run build             # compilation de l'interface
npm run lint:check        # ESLint
npm run types:check       # TypeScript
```

Les tests utilisent SQLite en mémoire et n'ont besoin ni de MySQL ni de la compilation de l'interface.

## 11. Organisation du code

```
app/Enums/                 valeurs fermées : rôles, statuts, types
app/Services/              logique métier
  Scoring/RankingCalculator.php    toutes les règles de calcul (sans base de données)
  ApplicationStateMachine.php      seul point d'entrée des changements de statut
  PostingWorkflow.php, ScreeningService.php, TestService.php, QcmService.php,
  DecisionService.php, ReportService.php, Anonymizer.php, …
app/Policies/              droits par objet
app/Http/Controllers/      Publique/ (portail), Candidate/ (espace candidat), Internal/ (personnel)
app/Http/Requests/         validation des formulaires
resources/js/pages/        public/, candidat/, interne/
resources/views/pdf/       avis, émargement, rapport final
routes/                    public.php, candidat.php, interne.php, console.php (tâches planifiées)
database/seeders/          DemoSeeder (démonstration), InitialSeeder (mise en service)
```

## 12. Dépendances : une précision

`composer.lock` fixe les versions exactes avec lesquelles l'application a été testée. Si `composer install` échoue sur ce fichier, supprimez `composer.lock` et lancez `composer update` : les contraintes de `composer.json` suffisent. Le détail est dans `docs/BILAN.md`, section « Environnement de construction ».
