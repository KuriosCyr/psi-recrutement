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

> Procédure rejouée le 23 décembre 2026 sur Windows 11 avec WampServer (Apache 2.4.58, PHP 8.3.0, MySQL 8.2.0, MariaDB 11.2.2 installé à côté). Après l'étape 6, `php artisan recrutement:diagnostic` dit ce qui manque.

1. Installez **WampServer 3.3 ou plus** (PHP 8.3 ou plus, MySQL 8), **Composer** (getcomposer.org, installeur Windows : choisissez le `php.exe` de `C:\wamp64\bin\php\php8.3.x`), **Node.js 22 LTS** et **Git**.
   - **Plusieurs versions de Node sur le poste** (nvm, fnm) : vérifiez `node -v` dans le dossier du projet. Une version 18 fait échouer `npm run build` (Vite 7). Avec fnm : `fnm install 22`, puis `fnm use 22` dans le terminal où vous lancez `npm`.
2. **Extensions PHP** (icône WAMP → PHP → Extensions) : `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `intl`. WAMP a deux fichiers `php.ini` : celui du site (`C:\wamp64\bin\php\php8.3.x\phpForApache.ini`, ouvert par le menu WAMP) et celui de la ligne de commande (`C:\wamp64\bin\php\php8.3.x\php.ini`). Les extensions doivent être actives dans les deux.
   - **Taille des fichiers envoyés** : il faut au moins `upload_max_filesize = 10M` et `post_max_size = 12M`. Des valeurs plus hautes conviennent. Ces deux fichiers servent à **tous** les sites du poste : plutôt que de les modifier, réglez ces limites pour ce seul site dans l'hôte virtuel (étape 7).
3. **Modules Apache** (icône WAMP → Apache → Modules) : `rewrite_module` est **obligatoire**. `deflate_module`, `headers_module` et `expires_module` sont conseillés (compression et cache) ; sans eux, le site fonctionne. Redémarrez les services.
4. Dans phpMyAdmin, créez la base `psi_recrutement` (interclassement `utf8mb4_unicode_ci`). Choisissez bien le serveur **MySQL** : WAMP propose aussi MariaDB, sur un autre port (par défaut MySQL écoute sur **3306**, MariaDB sur **3307** ; voir `mysqlPortUsed` dans `C:\wamp64\wampmanager.conf`). En ligne de commande :

```bat
C:\wamp64\bin\mysql\mysql8.x.x\bin\mysql.exe -h127.0.0.1 -P3306 -uroot -e "CREATE DATABASE psi_recrutement CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

5. Récupérez le code et préparez `.env` **avant** de compiler (le nom du site est lu à la compilation) :

```bat
cd C:\wamp64\www
git clone https://github.com/KuriosCyr/psi-recrutement.git
cd psi-recrutement
git config core.fileMode false
copy .env.example .env
```

   `git config core.fileMode false` évite que Git signale `artisan` comme modifié : Windows ne connaît pas le droit d'exécution.

   Dans `.env`, pour un poste de travail :

```
APP_URL=http://recrutement.local
DB_PORT=3306
DB_DATABASE=psi_recrutement
DB_USERNAME=root
DB_PASSWORD=
QUEUE_CONNECTION=sync
MAIL_MAILER=log
```

   `QUEUE_CONNECTION=sync` évite de lancer un traitement à part : les e-mails sont produits tout de suite, dans `storage\logs\laravel.log`. Sur un serveur, gardez `database` (section 5).

6. Installez, compilez, chargez la démonstration :

```bat
composer install
php artisan key:generate
npm ci
npm run build
php artisan migrate --seed
php artisan recrutement:diagnostic
```

   `php artisan key:generate` seulement si `APP_KEY` est vide dans `.env` : une nouvelle clé rend illisibles les sessions et données chiffrées existantes. Comptez plusieurs minutes pour `composer install`, `npm ci` et `npm run build` sur un poste Windows (antivirus). À ce stade, le diagnostic signale deux points « À voir » normaux : e-mails écrits dans le journal, tâches automatiques jamais lancées.

7. Créez un **hôte virtuel** `recrutement.local` vers `C:/wamp64/www/psi-recrutement/public`.
   - **Par WAMP** : page d'accueil de WAMP (http://localhost) → « Add a Virtual Host », puis clic droit sur l'icône → Outils → Redémarrer le DNS.
   - **À la main** : ajoutez ce bloc à la fin de `C:\wamp64\bin\apache\apache2.4.x\conf\extra\httpd-vhosts.conf`. Les deux lignes `php_value` règlent la taille des fichiers pour ce site seulement :

```apache
<VirtualHost *:80>
  ServerName recrutement.local
  DocumentRoot "C:/wamp64/www/psi-recrutement/public"
  <Directory "C:/wamp64/www/psi-recrutement/public/">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require local
  </Directory>
  php_value upload_max_filesize 10M
  php_value post_max_size 12M
</VirtualHost>
```

   Ajoutez ensuite `127.0.0.1 recrutement.local` au fichier `C:\Windows\System32\drivers\etc\hosts` : il faut l'ouvrir **en administrateur** (Bloc-notes lancé en administrateur), sinon l'enregistrement est refusé. Vérifiez la configuration avec `httpd.exe -t` (dossier `bin` d'Apache), puis redémarrez Apache (icône WAMP → Redémarrer les services).

8. Ouvrez `http://recrutement.local`. L'espace interne est à `http://recrutement.local/interne`. Connecté en administrateur, le tableau de bord affiche l'**état du système**, avec les limites de `php.ini` vues par le site (celles du diagnostic sont celles de la ligne de commande).
9. **E-mails réels** — avant le premier envoi avec la démonstration, mettez votre adresse dans `MAIL_ALWAYS_TO` : tous les e-mails partent alors vers elle seule. Les candidats fictifs ont des adresses en gmail.com, outlook.fr…, qui peuvent appartenir à de vraies personnes. Puis :

```
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.office365.com
MAIL_PORT=587
MAIL_USERNAME=recrutement@exemple.org
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="recrutement@exemple.org"
MAIL_ALWAYS_TO=votre.adresse@exemple.org
```

   - Ce projet utilise `MAIL_SCHEME`, pas `MAIL_ENCRYPTION` : `null` avec le port 587 (STARTTLS), `smtps` avec le port 465. Ne recopiez pas `MAIL_ENCRYPTION=tls` d'un autre projet : la valeur `tls` dans `MAIL_SCHEME` fait échouer l'envoi.
   - Gmail : `smtp.gmail.com`, port 587, et un **mot de passe d'application** (16 caractères), pas le mot de passe du compte.
   - Office 365 : SMTP AUTH doit être activé sur la boîte, et `MAIL_FROM_ADDRESS` doit être l'adresse du compte connecté.
   - Lancez `php artisan config:clear`, vérifiez que l'état du système affiche « Redirection des e-mails : active », puis testez avec **Modèles d'e-mails → M'envoyer un essai** (administrateur). **Videz `MAIL_ALWAYS_TO` avant la mise en service.**

Sans hôte virtuel, `php artisan serve` suffit pour essayer, avec `APP_URL=http://127.0.0.1:8000`.

| Problème | Cause probable |
|---|---|
| Page d'accueil correcte, 404 Apache sur le reste | `rewrite_module` désactivé, ou hôte virtuel qui ne pointe pas sur `public` |
| `recrutement.local` introuvable dans le navigateur | ligne absente du fichier `hosts` (enregistré sans droits administrateur ?), ou Apache pas redémarré |
| `could not find driver` | `pdo_mysql` absent du `php.ini` de la ligne de commande |
| `Access denied` ou `Connection refused` | mauvais compte ou mauvais port dans `.env` (MySQL ou MariaDB) |
| `cURL error 60` avec Composer | installez Composer avec le PHP de WAMP, ou renseignez `curl.cainfo` dans `php.ini` |
| `npm run build` échoue dès le début | Node trop ancien : `node -v` doit afficher 20 ou plus (22 conseillé) |
| `Vite manifest not found` | `npm run build` pas lancé |
| Une modification de `.env` sans effet | `php artisan config:clear` |
| Envoi d'essai refusé : `535` ou `Authentication unsuccessful` | mot de passe refusé (Gmail : mot de passe d'application ; Office 365 : SMTP AUTH désactivé sur la boîte) |
| Envoi d'essai refusé : `SendAsDenied` (Office 365) | `MAIL_FROM_ADDRESS` différente du compte connecté |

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
| `recrutement:rappels-convocations` | 8 h | rappel la veille d'une épreuve |
| QCM dont le temps est écoulé | toutes les 5 min | note les tests jamais envoyés, sur les réponses enregistrées |
| `recrutement:relancer-evaluateurs` | 9 h | relance les membres de comité en retard |
| `recrutement:anonymiser` | 2 h | anonymise les dossiers non retenus après N mois (24 par défaut) |
| `recrutement:purger-televersements` | 3 h | supprime les fichiers provisoires de plus de 48 h |

`php artisan schedule:list` affiche le calendrier, `php artisan recrutement:diagnostic` signale un planificateur ou une file d'attente à l'arrêt. L'administrateur voit la même chose sur son tableau de bord. Chaque commande peut se lancer à la main.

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
- [ ] `MAIL_ALWAYS_TO` **vide** (l'état du système passe en erreur sinon)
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

### Tests de bout en bout (navigateur réel)

`tests/e2e` rejoue des parcours complets dans Chromium avec Playwright :

- `parcours.spec.ts` : pour chaque rôle (visiteur, candidat, admin, DRH, RH, manager, membre de comité), ouvre toutes les pages accessibles par les liens et échoue sur une erreur serveur, une erreur JavaScript ou un lien cassé ;
- `candidature.spec.ts` : candidature sans compte (CV, questions de l'avis, consentement) jusqu'à la page de suivi, et retour au résumé des erreurs si le formulaire est incomplet ;
- `demande.spec.ts` : demande rédigée par le manager, validée par le DRH, transformée en avis par le RH ;
- `evaluation.spec.ts` : déclaration des conflits d'intérêts puis notation d'un dossier par un membre du comité.

Ils tournent sur une **base à part**, `psi_recrutement_e2e` (à créer une fois, comme la base du site), rechargée avec la démonstration à chaque lancement. Le nom doit finir par `_e2e` : le lancement refuse toute autre base. Le serveur de test est lancé automatiquement sur le port 8010, sans envoi d'e-mail.

```bash
npm run build                     # l'interface doit être compilée
npx playwright install chromium   # une fois (ou E2E_CHANNEL=chrome pour utiliser Google Chrome)
npm run e2e                       # tout, base rechargée (compter 20 à 40 minutes)
E2E_SKIP_RESET=1 npx playwright test candidature   # un fichier, sans recharger la base
```

Rapport détaillé (captures et traces des échecs) : `npx playwright show-report`. Avec `AUDIT_DIR=dossier`, le parcours garde une capture de chaque page.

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
