# BookShare — Tous les fichiers du projet expliqués un par un

> **But de ce document :** pour chaque fichier du dépôt, savoir **ce qu'il contient**, **à quoi il sert** et **avec quels autres fichiers il travaille**.
> Il couvre les 218 fichiers versionnés dans Git, du front (Twig, CSS, Stimulus) au back (contrôleurs, services, entités, base de données), plus l'infrastructure (Docker, CI) et les tests.
>
> Les dossiers générés automatiquement (`vendor/`, `var/`, `public/uploads/`…) ne sont pas versionnés : ils sont expliqués à la fin, en section 15.

---

## Sommaire

0. [Avant de commencer : comment les fichiers travaillent ensemble](#0-avant-de-commencer--comment-les-fichiers-travaillent-ensemble)
1. [Racine du projet](#1-racine-du-projet)
2. [Docker et serveur web (FrankenPHP)](#2-docker-et-serveur-web-frankenphp)
3. [GitHub : CI et automatisations](#3-github--ci-et-automatisations)
4. [`bin/` et `public/` : les points d'entrée](#4-bin-et-public--les-points-dentrée)
5. [`config/` : la configuration de Symfony](#5-config--la-configuration-de-symfony)
6. [`migrations/` : l'historique de la base de données](#6-migrations--lhistorique-de-la-base-de-données)
7. [`src/Entity` et `src/Enum` : les données](#7-srcentity-et-srcenum--les-données)
8. [`src/Repository` et `src/Model` : lire les données](#8-srcrepository-et-srcmodel--lire-les-données)
9. [`src/Form` : les formulaires](#9-srcform--les-formulaires)
10. [`src/Security` : connexion et droits](#10-srcsecurity--connexion-et-droits)
11. [`src/Service` et `src/Exception` : la logique métier](#11-srcservice-et-srcexception--la-logique-métier)
12. [`src/Controller` : les pages et actions](#12-srccontroller--les-pages-et-actions)
13. [`templates/` : les vues Twig (le HTML)](#13-templates--les-vues-twig-le-html)
14. [`assets/` : CSS et JavaScript (Stimulus)](#14-assets--css-et-javascript-stimulus)
15. [`src/Factory`, `src/Story` et `tests/` : données de test et tests automatiques](#15-srcfactory-srcstory-et-tests--données-de-test-et-tests-automatiques)
16. [`docs/` et documents du projet](#16-docs-et-documents-du-projet)
17. [Ce qui n'est pas dans Git (mais existe sur ton disque)](#17-ce-qui-nest-pas-dans-git-mais-existe-sur-ton-disque)
18. [Trois parcours complets, fichier par fichier](#18-trois-parcours-complets-fichier-par-fichier)

---

## 0. Avant de commencer : comment les fichiers travaillent ensemble

Quand quelqu'un ouvre une page de BookShare, la requête traverse toujours les mêmes types de fichiers :

```
Navigateur
   │  (https://localhost/announcements?q=harry)
   ▼
frankenphp/Caddyfile ........ le serveur web reçoit la requête
   ▼
public/index.php ............ seul fichier PHP appelé directement : démarre Symfony
   ▼
src/Kernel.php .............. charge config/ (bundles, packages, services, routes)
   ▼
#[Route] dans src/Controller  le routeur choisit la méthode du contrôleur
   ▼
src/Security/Voter .......... a-t-il le droit ? (sinon 403)
   ▼
src/Form .................... le formulaire valide les données (+ jeton CSRF)
   ▼
src/Service ................. la logique métier (publier, échanger, supprimer…)
   ▼
src/Repository + src/Entity . Doctrine lit/écrit dans MySQL
   ▼
templates/*.html.twig ....... Twig fabrique le HTML
   ▼
assets/ ..................... CSS + contrôleurs Stimulus rendent la page jolie et interactive
```

**Le vocabulaire :**

- **Entité** : une classe PHP = une table SQL. Une instance = une ligne.
- **Repository** : la classe qui fait les requêtes de lecture pour une entité.
- **Service** : une classe qui contient une action métier, appelée par les contrôleurs.
- **Voter** : une classe qui répond « oui/non » à « cet utilisateur peut-il faire ça ? ».
- **Soft delete** (suppression douce) : on ne supprime jamais une ligne, on remplit une date `inactivatedAt` (ou `deletedAt` pour un compte). C'est la règle partout dans le projet.
- **Injection de dépendances** : tu ne fais jamais `new ExchangeManager()`. Tu écris le paramètre `ExchangeManager $manager` dans un constructeur ou une méthode, et Symfony le fournit tout seul (grâce à `autowire: true` dans `config/services.yaml`).

---

## 1. Racine du projet

### `composer.json`
**Contient** la liste des bibliothèques PHP dont le projet a besoin (les « dépendances »), séparées en deux groupes :

- `require` (production) :
  - Symfony : `framework-bundle`, `form`, `validator`, `security-bundle`, `mailer`, `rate-limiter`, `asset-mapper`, `stimulus-bundle`, `twig-bundle`…
  - Doctrine : `doctrine-bundle`, `doctrine/orm` et le bundle des migrations.
  - `easycorp/easyadmin-bundle` pour l'admin.
  - `symfonycasts/reset-password-bundle` et `symfonycasts/verify-email-bundle` pour les emails de compte.
- `require-dev` (développement seulement) : `phpunit`, `zenstruck/foundry` (fausses données), `php-cs-fixer` (style du code), `maker-bundle` (commandes `make:`), `web-profiler-bundle` (barre de debug), `browser-kit` et `css-selector` (pour les tests fonctionnels).

**Sert à :** `composer install` lit ce fichier et télécharge tout dans `vendor/`. Il contient aussi l'`autoload`, qui associe le namespace `App\` au dossier `src/` (c'est pour ça que `App\Service\ExchangeManager` est trouvé dans `src/Service/ExchangeManager.php`), et des `scripts` lancés après chaque installation (vider le cache, installer les assets).

### `composer.lock`
**Contient** la version **exacte** installée de chaque bibliothèque, et de leurs propres dépendances (environ 10 000 lignes générées automatiquement).
**Sert à :** garantir que tout le monde (toi, ton prof, la CI) installe exactement les mêmes versions. On ne le modifie jamais à la main : c'est `composer require` ou `composer update` qui le réécrit.

### `symfony.lock`
**Contient** la liste des « recettes » Symfony Flex déjà appliquées, avec leur version.
**Sert à :** quand tu installes un bundle, Flex crée automatiquement ses fichiers de config (par exemple `config/packages/security.yaml`). Ce fichier mémorise ce qui a été fait, pour ne pas le refaire. Il est généré, on n'y touche pas.

### `importmap.php`
**Contient** la liste des fichiers JavaScript que le navigateur peut importer :
- `app` → `assets/app.js` (le point d'entrée, `entrypoint: true`) ;
- `@hotwired/stimulus` en version 3.2.2 (téléchargé dans `assets/vendor/`) ;
- `@symfony/stimulus-bundle` (le chargeur qui trouve tes contrôleurs Stimulus).

**Sert à :** c'est le cœur d'**AssetMapper**. Pas de Webpack, pas de `npm run build` : le navigateur charge directement les modules JS grâce à une « import map » que Twig écrit dans la page avec `{{ importmap('app') }}` (dans `templates/base.html.twig`).

### `.env`
**Contient** les variables d'environnement par défaut :
- `APP_ENV` (dev/prod/test) ;
- `APP_SECRET` (clé pour signer les cookies, les liens et les jetons) ;
- `APP_SHARE_DIR`, `SERVER_NAME` et `DEFAULT_URI` (adresse du site, utilisée pour générer les liens absolus dans les emails) ;
- `DATABASE_URL` (connexion MySQL) ;
- `MAILER_DSN` (`smtp://mailer:1025`, c'est-à-dire Mailpit).

**Sert à :** Symfony lit ces valeurs au démarrage. Le code y accède avec `%env(NOM)%` dans les fichiers YAML.

⚠️ Ce fichier est versionné et contient le vrai mot de passe de ta base. La bonne pratique : garder des valeurs factices dans `.env` et mettre les vraies dans `.env.local`, qui est ignoré par Git.

### `.env.test`
**Contient** les variables propres aux tests :
- `KERNEL_CLASS` ;
- un `APP_SECRET` de test ;
- `TEST_DATABASE_URL`, une base **SQLite** dans `var/` ;
- `MAILER_DSN=null://null`, pour qu'aucun vrai email ne parte.

**Sert à :** quand PHPUnit tourne (`APP_ENV=test`), ces valeurs remplacent celles de `.env`. La base de test est séparée de ta base de dev, donc les tests ne touchent jamais tes données.

### `.gitignore`
**Contient** la liste des fichiers que Git doit ignorer :
- `vendor/`, `var/` ;
- `.env.local` et tous les `.env.*` (sauf `.env.test`, qui ne contient pas de secret) ;
- `public/uploads/` (les photos envoyées par les utilisateurs) ;
- `public/assets/` et `assets/vendor/` (générés par AssetMapper) ;
- les caches de PHPUnit et de php-cs-fixer, et `.DS_Store`.

**Sert à :** ne pas envoyer sur GitHub des fichiers générés, lourds ou secrets.

### `.gitattributes`
**Contient** des règles Git :
- tous les fichiers texte en fin de ligne `LF` (format Unix) ;
- `composer.lock` fusionné avec la stratégie `ours` en cas de conflit ;
- les images marquées comme binaires.

**Sert à :** éviter les problèmes de retours à la ligne Windows/Mac, qui casseraient les scripts shell dans Docker.

### `.editorconfig`
**Contient** les règles de mise en forme pour tous les éditeurs (VS Code, PhpStorm…) :
- UTF-8, indentation de 4 espaces ;
- tabulations pour le `Dockerfile`, le `Caddyfile` et les `.sh` ;
- 2 espaces pour les YAML de Docker et de GitHub.

**Sert à :** que tout le monde écrive le code avec la même indentation, quel que soit l'éditeur.

### `.dockerignore`
**Contient** les fichiers à **ne pas** copier dans l'image Docker : `.git/`, `vendor/`, `var/`, `tests/`, `docs/`, les fichiers `.md`, les `compose*.yaml`…
**Sert à :** produire une image plus légère et plus rapide à construire, sans fichiers inutiles en production.

### `.php-cs-fixer.dist.php`
**Contient** la configuration de **PHP-CS-Fixer** : appliquer les règles de style `@Symfony` à tout le projet, sauf `var/`, `config/bundles.php` et `config/reference.php`.
**Sert à :** `vendor/bin/php-cs-fixer fix` reformate automatiquement le code (espaces, guillemets, ordre des `use`…). La CI lance `php-cs-fixer check` et échoue si le style n'est pas respecté.

### `phpunit.dist.xml`
**Contient** la configuration de **PHPUnit** :
- les tests sont dans `tests/` et `tests/bootstrap.php` est lancé avant eux ;
- `APP_ENV=test` est forcé ;
- le test échoue s'il y a un avertissement, une notice ou une dépréciation (`failOnDeprecation`, `failOnNotice`, `failOnWarning`) ;
- la couverture de code est calculée sur `src/`.

**Sert à :** `bin/phpunit` lit ce fichier pour savoir quoi lancer et comment.

### `Dockerfile`
Voir la [section 2](#2-docker-et-serveur-web-frankenphp).

### `compose.yaml`, `compose.override.yaml`, `compose.prod.yaml`
Voir la [section 2](#2-docker-et-serveur-web-frankenphp).

### `LICENSE`
**Contient** la licence MIT du template « Symfony Docker » (copyright Fabien Potencier, le créateur de Symfony).
**Sert à :** dire légalement ce qu'on a le droit de faire avec le code du template de départ. Ton projet est parti de ce template.

### `README.md`
**Contient** la présentation de BookShare : fonctionnalités, stack, installation, comptes de démonstration, configuration (`.env` / `.env.local`), tests et organisation du code.
**Sert à :** la page d'accueil du dépôt sur GitHub, et le guide d'installation pour quelqu'un qui clone le projet.

### `CHECKLIST.md`, `REVISION_ORAL.md`, `docs/journal-mise-en-place.md`
Voir la [section 16](#16-docs-et-documents-du-projet).

### `translations/.gitignore`
**Contient** rien (fichier vide).
**Sert à :** Git ne versionne pas les dossiers vides. Ce fichier vide force Git à garder le dossier `translations/`, où iraient les fichiers de traduction (ton app est seulement en français, avec des textes écrits directement dans le code et les templates).

---

## 2. Docker et serveur web (FrankenPHP)

Docker fait tourner toute l'application dans des « conteneurs ». Tu n'as pas besoin d'installer PHP ou MySQL sur ton Mac.

### `Dockerfile`
**Contient** la recette pour construire l'image du conteneur PHP, en plusieurs « étapes » (*multi-stage*) :
1. `frankenphp_upstream` : part de l'image officielle `dunglas/frankenphp` en **PHP 8.5**.
2. `frankenphp_base` :
   - installe les extensions PHP (dont `pdo_mysql`, pour parler à MySQL) et Composer ;
   - copie `frankenphp/conf.d/10-app.ini`, `docker-entrypoint.sh` et le `Caddyfile` ;
   - définit le point d'entrée (`ENTRYPOINT`) et la commande de démarrage (`CMD frankenphp run`).
3. `frankenphp_dev` : ajoute Xdebug et la config dev, et relance le serveur quand un fichier change (`--watch`).
4. `frankenphp_prod_builder` / `frankenphp_prod` : `php.ini` de production, installation des dépendances sans les outils de dev, cache préchauffé.

**Sert à :** `docker compose build` construit l'image à partir de ce fichier.

### `compose.yaml`
**Contient** la liste des conteneurs (« services ») qui tournent ensemble :
- `php` : FrankenPHP + ton code, sur les ports 80 et 443 (HTTP/HTTPS) ;
- `database` : MySQL 8 (base `app`), avec un volume pour garder les données entre deux redémarrages ;
- `phpmyadmin` : interface web de la base sur http://localhost:8080.

**Sert à :** `docker compose up` démarre tout. Les services se parlent par leur nom : le PHP se connecte à `database:3306`.

### `compose.override.yaml`
**Contient** les ajouts **pour le développement**, chargés automatiquement par-dessus `compose.yaml` :
- monte ton dossier dans le conteneur (`./:/app`) : une modification sur ton Mac est visible tout de suite ;
- active Xdebug et le mode `watch` ;
- expose le port de MySQL ;
- ajoute le service **`mailer`** : **Mailpit**, qui attrape tous les emails envoyés et les affiche sur http://localhost:8025.

**Sert à :** avoir un environnement de dev confortable sans changer le fichier de base.

### `compose.prod.yaml`
**Contient** les réglages pour la **production** : utiliser l'image `frankenphp_prod` et les secrets (`APP_SECRET`, Mercure) passés en variables d'environnement.
**Sert à :** `docker compose -f compose.yaml -f compose.prod.yaml up` pour déployer sur un serveur. Voir `docs/production.md`.

### `frankenphp/Caddyfile`
**Contient** la configuration du serveur web **Caddy**, intégré à FrankenPHP :
- le nom du site (`localhost`) ;
- la racine publique `/app/public` ;
- la compression (zstd, brotli, gzip) ;
- la configuration de **Mercure** (temps réel, non utilisé par ton app) ;
- la réécriture d'URL : toute requête qui ne correspond pas à un vrai fichier est réécrite vers `index.php` (`rewrite @phpRoute index.php`) ;
- le bloc `php @frontController` avec un `worker` sur `./public/index.php` : en **mode worker**, FrankenPHP garde l'application Symfony chargée en mémoire entre deux requêtes, ce qui la rend plus rapide ;
- `file_server` : sert les fichiers statiques (CSS, photos) et cache les `.php`.

**Sert à :** c'est le « Apache/Nginx » du projet. Il gère aussi automatiquement le **HTTPS** (certificat local).

### `frankenphp/docker-entrypoint.sh`
**Contient** un script shell lancé à chaque démarrage du conteneur PHP. Il :
1. lance `composer install` si `vendor/` est vide ;
2. **attend que MySQL soit prêt** (jusqu'à 60 essais, une seconde d'écart) ;
3. lance **automatiquement les migrations** Doctrine s'il y en a (sans `--all-or-nothing` : avec MySQL, chaque `CREATE`/`ALTER TABLE` valide la transaction, les migrations sont donc non transactionnelles) ;
4. affiche « PHP app ready! », puis passe la main à la commande normale du conteneur.

**Sert à :** pouvoir faire `docker compose up` sur une machine neuve et obtenir une app qui marche, base de données comprise.

### `frankenphp/conf.d/10-app.ini`
**Contient** les réglages PHP communs à tous les environnements :
- fuseau horaire UTC, `session.use_strict_mode` (sécurité des sessions) ;
- la configuration d'OPcache (performances) ;
- **tes réglages d'upload** : `upload_max_filesize = 10M` (taille d'une photo), `post_max_size = 100M` (taille de toute la requête), `max_file_uploads = 100` (nombre de fichiers par envoi).

**Sert à :** permettre de publier un pack avec beaucoup de photos. Ces valeurs doivent rester cohérentes avec les contraintes de `src/Form/BookItemType.php` (5 photos de 10 Mo maximum par livre).

### `frankenphp/conf.d/20-app.dev.ini`
**Contient** `xdebug.client_host = host.docker.internal`.
**Sert à :** permettre à Xdebug, dans le conteneur, de se connecter au débogueur de ton éditeur sur le Mac.

### `frankenphp/conf.d/20-app.prod.ini`
**Contient** le *preloading* OPcache (`config/preload.php`) et `opcache.validate_timestamps = 0`.
**Sert à :** les performances en production (PHP ne revérifie plus si les fichiers ont changé).

### `.devcontainer/devcontainer.json`
**Contient** la configuration d'un « Dev Container » VS Code : utiliser les fichiers compose, travailler dans le service `php`, installer les extensions Intelephense et PHP Debug.
**Sert à :** ouvrir le projet dans VS Code directement *à l'intérieur* du conteneur, avec tous les outils déjà installés. Optionnel, fourni par le template.

### `.devcontainer/compose.devcontainer.yaml`
**Contient** un ajout compose qui active Xdebug en mode debug (`start_with_request=yes`) pour le Dev Container.
**Sert à :** déboguer pas à pas dans VS Code quand tu utilises le Dev Container.

---

## 3. GitHub : CI et automatisations

### `.github/workflows/ci.yaml`
**Contient** le workflow d'**intégration continue** (GitHub Actions), lancé à chaque push sur `main` et à chaque pull request. Il :
1. construit les images Docker et démarre les conteneurs (`docker compose up --wait`) ;
2. vérifie que le site répond (`curl http://localhost`) et que Mercure répond ;
3. vérifie la syntaxe de tous les fichiers PHP de `src/` et `config/` (`php -l`) ;
4. lance les « lint » Symfony : `lint:yaml config`, `lint:twig templates` (aucune erreur de syntaxe Twig) et `lint:container` (tous les services s'injectent bien) ;
5. lance `php-cs-fixer check --diff` (le style du code) ;
6. joue les migrations, puis `doctrine:schema:validate` (les entités correspondent-elles exactement au schéma SQL ?) ;
7. lance `bin/phpunit` (tous les tests, sur la base SQLite de test).

Un second job, `lint`, passe **Super-Linter** sur les autres fichiers du dépôt (YAML, Markdown, Dockerfile, JS, CSS…). Certains validateurs sont désactivés, avec un commentaire qui explique pourquoi : le PHP est déjà vérifié dans le premier job.
**Sert à :** si un push casse quelque chose (style, base ou test), GitHub l'affiche en rouge. C'est un filet de sécurité automatique.

### `.github/dependabot.yaml`
**Contient** la configuration de **Dependabot** : chaque semaine, vérifier les mises à jour de l'image Docker, des paquets Composer et des actions GitHub.
**Sert à :** recevoir automatiquement des pull requests de mise à jour (préfixe `chore`), avec un délai de 7 jours avant de proposer une nouvelle version.

### `.github/linters/zizmor.yaml`
**Contient** une règle pour *zizmor* : les actions GitHub utilisées doivent être épinglées à une version précise (`ref-pin`).
**Sert à :** la sécurité de la CI : une action ne peut pas changer de code dans ton dos.

---

## 4. `bin/` et `public/` : les points d'entrée

### `public/index.php`
**Contient** 9 lignes : il charge l'autoloader (`vendor/autoload_runtime.php`), puis renvoie une fonction qui crée le `Kernel` avec l'environnement (`APP_ENV`) et le mode debug.
**Sert à :** c'est **le seul fichier PHP appelé par le serveur web**. Toutes les URL (`/`, `/announcements`, `/exchanges/3`…) passent par lui. Ensuite, c'est le routeur de Symfony qui choisit le contrôleur. Tout le reste de `public/` (photos, assets compilés) est servi directement en fichiers statiques.

### `bin/console`
**Contient** le script de la **console Symfony** : il crée le Kernel, puis une `Application` de console.
**Sert à :** toutes les commandes `bin/console …` :
- `doctrine:migrations:migrate` (appliquer les migrations) ;
- `debug:router` (lister les routes) ;
- `make:entity` (créer une entité) ;
- `cache:clear` (vider le cache) ;
- `foundry:load-fixtures main` (charger les données de test)…

Avec Docker, tu la lances comme ceci : `docker compose exec php bin/console …`.

### `bin/phpunit`
**Contient** 4 lignes, qui lancent le PHPUnit installé dans `vendor/`.
**Sert à :** exécuter les tests avec `docker compose exec php bin/phpunit`.

---

## 5. `config/` : la configuration de Symfony

Les fichiers YAML de `config/packages/` sont lus au démarrage. Le bloc `when@test:` ne s'applique qu'en environnement de test, `when@dev:` qu'en dev, `when@prod:` qu'en production.

### `config/bundles.php`
**Contient** la liste des **bundles** (plugins Symfony) activés, et dans quels environnements :
- Framework, Doctrine, Migrations, Security, Twig, TwigExtra ;
- EasyAdmin, Stimulus, ResetPassword, VerifyEmail ;
- TwigComponent (requis par EasyAdmin) ;
- Maker (dev) ; WebProfiler, Fixtures et Foundry (dev et test).

**Sert à :** dire à Symfony quels morceaux charger. Il est mis à jour automatiquement par Flex quand tu installes un paquet.

### `config/services.yaml`
**Contient** :
- 3 **paramètres** de l'application :
  - `app.uploads_dir` : le dossier disque des photos, `public/uploads` ;
  - `app.uploads_url` : l'URL publique, `/uploads` ;
  - `app.mailer_from` : l'expéditeur des emails, `noreply@bookshare.test`.
- la configuration par défaut des services : `autowire: true`, `autoconfigure: true`, et toutes les classes de `src/` déclarées comme services ;
- en test : les photos vont dans `var/test-uploads`, et le logger est remplacé par un `NullLogger` (qui n'écrit rien).

**Sert à :** c'est grâce à ce fichier que l'**injection de dépendances** marche partout. Les paramètres sont injectés avec `#[Autowire('%app.uploads_dir%')]` dans `ImageStorage`, `AccountMailer` et `ExchangeNotifier`.

### `config/routes.yaml`
**Contient** `controllers: resource: routing.controllers`.
**Sert à :** dire au routeur de lire les attributs `#[Route(...)]` écrits au-dessus des méthodes de `src/Controller/`. C'est pour ça qu'il n'y a pas de liste de routes en YAML.

### `config/routes/easyadmin.yaml`
**Contient** le chargement des routes générées par EasyAdmin (`type: easyadmin.routes`).
**Sert à :** créer automatiquement `/admin`, `/admin/announcement`, `/admin/user/{id}/edit`, etc., à partir de `DashboardController` et des `*CrudController`.

### `config/routes/framework.yaml`
**Contient** en dev seulement : les routes `/_error/{code}`.
**Sert à :** prévisualiser tes pages d'erreur (404, 500…) en dev.

### `config/routes/security.yaml`
**Contient** la route de **déconnexion** générée par le bundle de sécurité.
**Sert à :** faire exister l'URL `/logout`, que le pare-feu intercepte. La méthode `SecurityController::logout()` n'est jamais exécutée.

### `config/routes/web_profiler.yaml`
**Contient** en dev seulement : les routes `/_wdt` (la barre de debug en bas de page) et `/_profiler`.
**Sert à :** inspecter chaque requête : temps, requêtes SQL, utilisateur connecté, emails envoyés…

### `config/packages/security.yaml`  ⭐ important
**Contient** toute la **sécurité** :
- `password_hashers: auto` : les mots de passe sont hachés avec le meilleur algorithme disponible (bcrypt/argon2) ;
- le `provider` : les utilisateurs sont chargés depuis l'entité `User` **par leur email** ;
- le pare-feu `dev` : pas de sécurité sur le profiler et les assets ;
- le pare-feu `main` :
  - `user_checker` : `App\Security\UserChecker` (bloque les comptes désactivés ou supprimés) ;
  - `custom_authenticator` : `App\Security\LoginFormAuthenticator` (le formulaire de connexion) ;
  - `login_throttling` : **5 tentatives par minute** maximum (anti force brute, grâce à `symfony/rate-limiter`) ;
  - `logout` : `enable_csrf: true` (la déconnexion exige un jeton CSRF, donc un formulaire POST et non un simple lien) ;
- `access_control` : `/login` et `/register` publics, **`/admin` réservé à `ROLE_ADMIN`** ;
- en test : un hachage très rapide (`cost: 4`) pour accélérer les tests.

**Sert à :** c'est le fichier à citer pour toute question « comment la connexion est sécurisée ? ».

### `config/packages/csrf.yaml`
**Contient** :
- le jeton CSRF des formulaires Symfony a l'identifiant `submit` ;
- `stateless_token_ids` : `submit`, `authenticate`, `logout`.

**Sert à :** la protection **CSRF** (empêcher un autre site de faire envoyer un formulaire à ta place). Les jetons « stateless » ne sont pas stockés en session : ils sont vérifiés en comparant un cookie et un champ du formulaire, générés par `assets/controllers/csrf_protection_controller.js`. Les autres actions (`exchange_accept_3`, `wishlist_12`…) utilisent des jetons classiques stockés en session, vérifiés avec `isCsrfTokenValid()` dans les contrôleurs.

### `config/packages/doctrine.yaml`
**Contient** :
- la connexion : `url: '%env(resolve:DATABASE_URL)%'` ;
- le mapping : les entités sont dans `src/Entity`, décrites par des **attributs PHP** (`#[ORM\Column]`…) ;
- la stratégie de nommage `underscore` : `inactivatedAt` en PHP devient `inactivated_at` en SQL ;
- en test : la base `TEST_DATABASE_URL` (SQLite) ;
- en prod : les caches de requêtes et de résultats.

**Sert à :** relier Doctrine à MySQL et lui dire où trouver les entités.

### `config/packages/doctrine_migrations.yaml`
**Contient** le dossier des migrations (`migrations/`, namespace `DoctrineMigrations`).
**Sert à :** `make:migration` crée les fichiers à cet endroit, et `doctrine:migrations:migrate` les y lit.

### `config/packages/framework.yaml`
**Contient** `secret: '%env(APP_SECRET)%'` et `session: true`. En test : `test: true` et des sessions simulées dans des fichiers.
**Sert à :** la configuration de base du framework (clé secrète, sessions, nécessaires pour la connexion et les messages flash).

### `config/packages/mailer.yaml`
**Contient** `dsn: '%env(MAILER_DSN)%'`.
**Sert à :** dire au Mailer où envoyer les emails. En dev c'est Mailpit, en test c'est `null://null` (rien ne part, mais les tests peuvent vérifier qu'un email aurait été envoyé).

### `config/packages/reset_password.yaml`
**Contient** la configuration du bundle « mot de passe oublié » :
- le repository à utiliser : `ResetPasswordRequestRepository` ;
- `lifetime: 3600` : un lien est valable **1 heure** ;
- `throttle_limit: 900` : une seule demande toutes les **15 minutes** par compte.

**Sert à :** les règles de sécurité de la réinitialisation de mot de passe.

### `config/packages/asset_mapper.yaml`
**Contient** `paths: assets/` et `missing_import_mode: strict` (erreur si un `import` JS pointe vers un fichier inexistant ; en prod, simple avertissement).
**Sert à :** dire à AssetMapper où sont tes fichiers CSS et JS.

### `config/packages/twig.yaml`
**Contient** `file_name_pattern: '*.twig'`, et en test : `strict_variables: true`.
**Sert à :** configurer Twig. En test, utiliser une variable qui n'existe pas fait échouer le test au lieu d'afficher du vide, ce qui détecte les fautes de frappe dans les templates.

### `config/packages/twig_component.yaml`
**Contient** la configuration par défaut de Twig Components (le dossier `components/`).
**Sert à :** EasyAdmin a besoin de ce bundle. Ton application n'utilise pas de Twig Components : les dossiers `src/Twig/Components` et `templates/components` n'existent pas, et ce n'est pas un problème.

### `config/packages/translation.yaml`
**Contient** `default_locale: fr` et le dossier `translations/`.
**Sert à :** mettre l'application en français par défaut, notamment pour les messages de validation de Symfony (« Cette valeur ne doit pas être vide. »…).

### `config/packages/validator.yaml`
**Contient** la validation activée et, en test, `not_compromised_password: false`.
**Sert à :** en test, ne pas appeler le service en ligne « Have I Been Pwned », qui vérifie si un mot de passe a fuité. Les tests restent rapides et marchent hors ligne.

### `config/packages/web_profiler.yaml`
**Contient** en dev : la barre de debug activée ; en test : le profiler ne collecte rien.
**Sert à :** afficher la barre noire de debug en bas des pages en dev.

### `config/packages/zenstruck_foundry.yaml`
**Contient** la config de Foundry :
- Faker en français (`fr_FR`) avec la graine `2026`, pour obtenir les mêmes fausses données à chaque fois ;
- en dev : réinitialisation automatique de la base ;
- en test : la base est recréée (`schema`) avant les tests.

**Sert à :** générer les données de test et de dev ([section 15](#15-srcfactory-srcstory-et-tests--données-de-test-et-tests-automatiques)).

### `config/packages/cache.yaml`
**Contient** seulement la clé `framework: cache:` (le reste est en commentaires).
**Sert à :** garder la configuration de cache par défaut (sur le système de fichiers).

### `config/packages/property_info.yaml`
**Contient** `with_constructor_extractor: true`.
**Sert à :** permettre à Symfony de lire les types des propriétés déclarées dans les constructeurs. C'est un réglage technique ajouté par une recette Flex.

### `config/packages/routing.yaml`
**Contient** `default_uri: '%env(DEFAULT_URI)%'`.
**Sert à :** générer des **URL absolues** correctes (`https://localhost/...`) même hors d'une requête web, par exemple dans les emails ou dans les commandes console.

### `config/preload.php`
**Contient** une boucle qui charge les fichiers `var/cache/prod/*.preload.php`.
**Sert à :** le *preloading* OPcache en production, référencé par `frankenphp/conf.d/20-app.prod.ini`. PHP garde en mémoire les classes de Symfony, ce qui accélère le site.

### `config/reference.php`
**Contient** environ 1 500 lignes **générées automatiquement** : la description (les « formes » des tableaux) de toutes les options de configuration possibles.
**Sert à :** l'autocomplétion dans ton éditeur si tu écris la config en PHP. On ne le modifie pas, et php-cs-fixer l'ignore.

---

## 6. `migrations/` : l'historique de la base de données

Une migration est une classe PHP avec deux méthodes : `up()`, qui applique un changement au schéma SQL, et `down()`, qui l'annule. Doctrine retient dans la table `doctrine_migration_versions` celles qui ont déjà été jouées.

### `migrations/Version20261014072623.php`
**Contient** la **création initiale** de toutes les tables : `user`, `announcement`, `book`, `book_page`, `comment`, `exchange`, `message`, `wishlist`, avec leurs clés étrangères (par exemple `book.announcement_id → announcement.id`).
**Sert à :** créer la base à partir de rien. Elle a été générée par `make:migration` à partir des entités.

### `migrations/Version20261112134631.php`
**Contient** :
- l'index unique `uniq_exchange_announcement_requester` (une seule demande par utilisateur et par annonce) ;
- l'index unique `uniq_wishlist_user_book` (un livre une seule fois dans une wishlist) ;
- les colonnes `message.exchange_id`, `message.sender_id` et `wishlist.book_id` passées en `NOT NULL`.

**Sert à :** garantir l'intégrité des données **au niveau de la base**, en plus des vérifications PHP. C'est cette migration qui bloquait à cause de l'échange 8 en double (on l'a supprimé pour qu'elle passe).

### `migrations/Version20261112161805.php`
**Contient** la création de la table `reset_password_request` (selector, jeton haché, dates de demande et d'expiration, `user_id`).
**Sert à :** stocker les demandes de « mot de passe oublié ».

### `migrations/.gitignore`
Fichier vide : il garde le dossier dans Git même s'il était vide au départ.

---

## 7. `src/Entity` et `src/Enum` : les données

### `src/Kernel.php`
**Contient** la classe `Kernel`, qui hérite du Kernel de Symfony et utilise `MicroKernelTrait`. Elle n'autorise que les environnements `prod`, `dev` et `test`.
**Sert à :** c'est le « moteur » de l'application, créé par `public/index.php` et `bin/console`. Il charge les bundles, la configuration (`config/`) et les routes. Tu n'as presque jamais à y toucher.

> **Rappel :** une entité contient des **propriétés** (les colonnes), des attributs `#[ORM\...]` (comment les stocker) et des attributs `#[Assert\...]` (les règles de validation), plus des getters et setters. Les méthodes `addX()` et `removeX()` gardent les deux côtés d'une relation synchronisés.

### `src/Entity/User.php`  ⭐
**Contient** l'utilisateur. Colonnes :
- `email` : unique, sert d'identifiant de connexion ;
- `roles` : tableau JSON, par exemple `["ROLE_ADMIN"]` ;
- `password` : toujours **haché** ;
- `username` : unique, de 3 à 30 caractères, limité par la regex `/^[a-zA-Z0-9._-]+$/` parce qu'il apparaît dans l'URL `/users/alice` ;
- `avatarUrl` ;
- les dates `createdAt`, `cguValidatedAt`, `inactivatedAt`, `deletedAt` ;
- `isVerified` : l'email a-t-il été confirmé ?

Relations : ses demandes d'échange (`exchanges`), ses messages envoyés, ses commentaires, sa wishlist.

À noter aussi :
- `#[UniqueEntity]` sur `email` et `username` affiche un message clair si la valeur est déjà prise ;
- `getRoles()` ajoute toujours `ROLE_USER` ;
- `__serialize()` ne met pas le hash du mot de passe en session (seulement une empreinte crc32c) ;
- elle implémente `UserInterface` et `PasswordAuthenticatedUserInterface`, ce qui permet au système de sécurité de Symfony de l'utiliser.

**Sert à :** tout ce qui concerne un compte. Le pseudo est validé ici, une seule fois, pour l'inscription comme pour le profil.

### `src/Entity/Announcement.php`  ⭐
**Contient** l'annonce :
- `user` : le vendeur ;
- `title` : obligatoire, 255 caractères max ;
- `description` : 2000 caractères max ;
- `type` : l'enum `AnnouncementType`, Don ou Vente ;
- `price` : un `DECIMAL(10,2)`, positif ou nul ;
- `status` : l'enum `AnnouncementStatus`, `available` par défaut ;
- `inactivatedAt` (soft delete) et `createdAt`.

Relations : `exchanges` (les demandes reçues) et `comments`.

À noter aussi :
- la méthode `validatePrice()` avec `#[Assert\Callback]` impose une règle sur deux champs : **une vente doit avoir un prix, un don ne doit pas en avoir** ;
- `__toString()` renvoie `#12 Mon titre`, le libellé affiché dans les listes déroulantes d'EasyAdmin.

**Sert à :** une annonce regroupe **un ou plusieurs livres** : un pack, c'est une annonce avec plusieurs `Book`.

### `src/Entity/Book.php`
**Contient** un livre :
- `announcement` : l'annonce à laquelle il appartient ;
- `title` : obligatoire ;
- `author` ;
- `isbn` : validé par `#[Assert\Isbn]` ;
- `bookCondition` : l'enum `BookCondition` ;
- `genre`, `inactivatedAt`.

Relation : `pages` (ses photos, triées par `pageOrder`). Les wishlists qui contiennent ce livre se lisent avec `WishlistRepository` (pas de collection inverse inutile).

Méthodes utiles :
- `getActivePages()` renvoie les photos non supprimées ;
- `getCoverUrl()` renvoie l'URL de la première photo, ou `null` : la page affiche alors une couverture dessinée en CSS.

**Sert à :** décrire chaque livre d'une annonce.

### `src/Entity/BookPage.php`
**Contient** une **photo** d'un livre : `book`, `imgUrl` (le chemin `/uploads/books/xxxx.jpg`), `pageOrder` (1, 2, 3…), `uploadedAt`, `inactivatedAt`.
**Sert à :** stocker la liste des photos d'un livre. Le nom « page » vient du modèle de départ : une photo de couverture, de dos ou d'une page abîmée.

### `src/Entity/Exchange.php`  ⭐
**Contient** une **demande d'échange** :
- `announcement` ;
- `requester` : celui qui demande ;
- `status` : l'enum `ExchangeStatus`, `pending` par défaut ;
- `initiatedAt` et `completedAt` ;
- `messages` : la conversation.

Elle porte aussi une **contrainte d'unicité** : `#[ORM\UniqueConstraint]` en SQL et `#[UniqueEntity]` en PHP, sur le couple (annonce, demandeur).
**Sert à :** relier un acheteur et une annonce, avec un statut qui évolue. Toute la logique de changement de statut est dans `ExchangeManager`, pas ici.

### `src/Entity/Message.php`
**Contient** un message du chat : `exchange`, `sender`, `content`, `sentAt`, `inactivatedAt`.
**Sert à :** la conversation d'un échange. Les messages automatiques (« ✓ Demande acceptée… ») sont aussi des `Message`, créés par `ExchangeManager`.

### `src/Entity/Comment.php`
**Contient** un avis ou une question publique sous une annonce : `announcement`, `user`, `content`, `createdAt`, `inactivatedAt`.
**Sert à :** la section « Questions & avis » de la page d'une annonce. C'est différent des messages, qui sont privés.

### `src/Entity/Wishlist.php`
**Contient** une ligne de wishlist : `user`, `book`, `addedAt`, `inactivatedAt`, avec une contrainte d'unicité sur (user, book).
**Sert à :** mémoriser les livres qu'un utilisateur a mis de côté (le bouton ♥).

### `src/Entity/ResetPasswordRequest.php`
**Contient** une demande de réinitialisation : `user`, ainsi que `selector`, `hashedToken`, `requestedAt` et `expiresAt` (fournis par le `ResetPasswordRequestTrait` du bundle).
**Sert à :** le jeton envoyé par email n'est **jamais stocké en clair**, seulement son empreinte. Même avec un accès à la base, on ne peut pas réutiliser un lien.

### `src/Entity/.gitignore`
Fichier vide qui garde le dossier dans Git (vient de l'installation de Symfony).

> **Les Enums** sont des listes fermées de valeurs (PHP 8.1+). En base, on stocke la chaîne (`'pending'`) ; en PHP, on manipule `ExchangeStatus::Pending`. Impossible d'avoir une faute de frappe dans un statut.

### `src/Enum/AnnouncementStatus.php`
**Contient** les cas `Available`, `Reserved`, `Completed` (le retrait d'une annonce passe par `inactivatedAt`, pas par un statut), plus `label()` (« Disponible », « Réservé »…) et `color()` (la couleur du badge CSS : `green`, `ochre`…).
**Sert à :** l'état d'une annonce, qui suit l'échange : `available` → `reserved` quand un échange est accepté → `completed` quand il est terminé.

### `src/Enum/AnnouncementType.php`
**Contient** `Donation` (« Don ») et `Sale` (« Vente »), avec `label()` et `color()`.
**Sert à :** le type d'annonce, choisi dans le formulaire de publication et utilisé comme filtre de recherche.

### `src/Enum/BookCondition.php`
**Contient** `New`, `VeryGood`, `Good`, `Acceptable`, `Poor`, avec `label()` et `level()` (une note de 5 à 1).
**Sert à :** l'état d'un livre. `level()` dessine la jauge d'état (5 barres) dans les templates.

### `src/Enum/ExchangeStatus.php`
**Contient** `Pending`, `Accepted`, `Refused`, `Completed`, `Cancelled`, avec `label()`, `color()` et **`isOpen()`**, qui vaut vrai pour `pending` ou `accepted`.
**Sert à :** l'état d'un échange. `isOpen()` sert partout : peut-on encore envoyer un message ? Peut-on annuler ?

### `src/Enum/LabelledEnumTrait.php`
**Contient** un trait qui implémente `trans()` en renvoyant `label()`.
**Sert à :** grâce à l'interface `TranslatableInterface`, les formulaires Symfony (`EnumType`) et EasyAdmin (`ChoiceField`) affichent automatiquement « Très bon état » au lieu de « VeryGood ». Les 4 enums utilisent ce trait.

---

## 8. `src/Repository` et `src/Model` : lire les données

> Un **repository** hérite de `ServiceEntityRepository`. Il a déjà les méthodes `find($id)`, `findAll()`, `findBy([...])`, `findOneBy([...])` et `count([...])`. On y ajoute nos propres requêtes, écrites avec le **QueryBuilder** de Doctrine. Les valeurs passent toujours par `setParameter()`, jamais par concaténation : c'est ce qui **empêche l'injection SQL**.

### `src/Repository/AnnouncementRepository.php`  ⭐
**Contient** toutes les requêtes sur les annonces :
- `createActiveQueryBuilder()` (privée) : la base de toutes les requêtes publiques. Une annonce n'est visible que si elle n'est pas désactivée **et** si son vendeur n'est ni désactivé ni supprimé (jointure `innerJoin('a.user', 'u')`).
- `findLatestActive(6)` : les 6 dernières annonces, pour l'accueil.
- `findActiveBySeller($user)` : les annonces en ligne d'un vendeur, pour son profil public.
- `countCompletedBySeller($user)` : le nombre d'échanges terminés, un indicateur de confiance affiché sur le profil.
- `findActiveById($id)` : une annonce visible, ou `null` (ce qui donne une 404).
- `countActive()` : le compteur de l'accueil.
- **`searchActive($search, $page, $perPage)`** : **la recherche**.
  - Un mot tapé est cherché avec `LIKE` dans le titre et la description de l'annonce, **et** dans le titre, l'auteur et l'ISBN de ses livres, grâce à une sous-requête `EXISTS(...)`.
  - Puis viennent les filtres type, genre, état, prix max (un don, sans prix, passe toujours) et « disponibles uniquement ».
  - Puis le tri : récentes, ou prix croissant ou décroissant avec `COALESCE(a.price, 0)` pour qu'un don compte comme gratuit.
  - Enfin la pagination (`setFirstResult` et `setMaxResults`). La méthode renvoie un `Paginator`, qui donne aussi le nombre total de résultats.
- `activeBookDql()` (privée) : fabrique la sous-requête `SELECT 1 FROM Book … WHERE …` utilisée dans les `EXISTS`.
- `findByOwner($user)` : **toutes** les annonces d'un utilisateur, retirées comprises, pour « Mes annonces ».
- `countPendingRequestsByOwner($user)` : le nombre de demandes en attente par annonce (le badge « 2 demandes en attente »).

**Sert à :** c'est ici qu'est **tout le SQL** des annonces. Les contrôleurs appellent ces méthodes, ils n'écrivent jamais de requête eux-mêmes.

### `src/Repository/BookRepository.php`
**Contient** :
- `findActiveByAnnouncements($announcements)` : les livres actifs de plusieurs annonces **en une seule requête**, groupés par identifiant d'annonce. Ça évite le problème « N+1 », qui ferait une requête par carte d'annonce.
- `findGenres()` : la liste des genres distincts des livres en ligne, pour la liste déroulante du filtre.

**Sert à :** afficher les livres d'une liste d'annonces efficacement, et construire les filtres.

### `src/Repository/CommentRepository.php`
**Contient** `findActiveByAnnouncement($announcement)` : les commentaires actifs d'une annonce dont l'auteur est toujours actif, du plus ancien au plus récent.
**Sert à :** la section « Questions & avis » de `announcement/show.html.twig`.

### `src/Repository/ExchangeRepository.php`
**Contient** `findForUser($user)` : tous les échanges où l'utilisateur est **demandeur OU vendeur**, avec l'annonce, le vendeur et le demandeur chargés dans la même requête.
**Sert à :** la page « Mes échanges », et la suppression de compte (pour annuler les échanges en cours).

### `src/Repository/MessageRepository.php`
**Contient** `findActiveByExchange($exchange)` : les messages d'un échange dans l'ordre chronologique.
**Sert à :** afficher la conversation dans `exchange/show.html.twig`.

### `src/Repository/UserRepository.php`
**Contient** :
- `upgradePassword()` : Symfony la rappelle automatiquement pour re-hacher un mot de passe avec un algorithme plus récent quand l'utilisateur se connecte ;
- `findActiveByUsername($username)` : un membre visible (ni désactivé ni supprimé), pour la page `/users/{username}`.

**Sert à :** charger les utilisateurs.

### `src/Repository/WishlistRepository.php`
**Contient** :
- `findActiveForUser($user)` : la wishlist d'un utilisateur, uniquement les livres encore en ligne (livre, annonce et vendeur actifs) ;
- `findBookIdsForUser($user, $books)` : parmi des livres donnés, lesquels sont déjà dans la wishlist. Le résultat a la forme `[12 => true, 15 => true]`, ce qui permet d'afficher le cœur **plein**.

**Sert à :** la page Wishlist et l'état des boutons ♥.

### `src/Repository/BookPageRepository.php`
**Contient** seulement le constructeur et des exemples commentés générés par `make:entity`.
**Sert à :** il est obligatoire, parce que l'entité `BookPage` le déclare (`repositoryClass`). Aucune requête spéciale n'y est nécessaire : `find()` suffit, utilisé automatiquement par la route de suppression de photo.

### `src/Repository/ResetPasswordRequestRepository.php`
**Contient** `createResetPasswordRequest()` et les méthodes du `ResetPasswordRequestRepositoryTrait` du bundle (trouver, supprimer ou nettoyer les demandes expirées).
**Sert à :** le bundle « mot de passe oublié » l'utilise pour enregistrer et retrouver les demandes. Il est déclaré dans `config/packages/reset_password.yaml`.

### `src/Repository/.gitignore`
Fichier vide qui garde le dossier dans Git.

### `src/Model/AnnouncementSearch.php`  ⭐
**Contient** un petit objet en lecture seule (`readonly`) avec les critères de recherche : `term`, `type`, `genre`, `condition`, `maxPrice`, `availableOnly`, `sort`. Il a aussi :
- la constante `SORTS` (« Plus récentes », « Prix croissant », « Prix décroissant ») ;
- **`fromRequest($request)`**, qui lit `?q=…&type=…&genre=…&condition=…&max_price=…&available=1&sort=…` dans l'URL. Toute valeur invalide est **ignorée** au lieu de provoquer une erreur : `AnnouncementType::tryFrom()` renvoie `null` si le type n'existe pas, un prix non numérique est ignoré, un tri inconnu devient `recent`. Une virgule dans le prix (« 9,50 ») est acceptée.
- `hasFilters()`, qui indique si au moins un filtre est actif (pour afficher le bouton « Réinitialiser »).

**Sert à :** séparer « lire et nettoyer l'URL » (ici) de « faire la requête SQL » (dans le repository). Une URL bricolée ne peut jamais faire planter la page. Ce n'est **pas** une entité : rien n'est stocké en base.

---

## 9. `src/Form` : les formulaires

> Un **FormType** décrit les champs d'un formulaire et leurs contraintes. Dans le contrôleur, on écrit `createForm(XType::class)`, puis `handleRequest($request)`, puis `isSubmitted() && isValid()`. Le **jeton CSRF** est ajouté et vérifié automatiquement. Dans Twig, `form_start(form)`, `form_row(form.champ)` et `form_end(form)` génèrent le HTML.

### `src/Form/BookPublicationType.php`  ⭐
**Contient** le formulaire **Publier / Modifier une annonce** :
- `title` (facultatif pour un livre seul), `type` (`EnumType` sur `AnnouncementType`), `price` (`MoneyType` en EUR, positif ou nul), `description` (2000 caractères max) ;
- `books` : une **`CollectionType`** de `BookItemType`, avec `allow_add`, `allow_delete` et un `prototype` (le modèle HTML d'un nouveau livre, utilisé par le JavaScript). Il faut au moins 1 livre et au plus `MAX_BOOKS = 100`.

Une contrainte `Callback` lance `validatePublication()`, qui vérifie les règles sur plusieurs champs :
- un pack (plus d'un livre) doit avoir un titre ;
- une vente doit avoir un prix.

Ce formulaire n'est lié à aucune entité : il produit un **tableau** de données, transformé en entités par `AnnouncementPublisher`.

**Sert à :** la page `/books/new` et la page `/announcements/{id}/edit`.

### `src/Form/BookItemType.php`
**Contient** les champs d'**un livre** :
- `title` (obligatoire), `author`, `genre`, `isbn` (contrainte `Isbn`), `bookCondition` (`EnumType` sur `BookCondition`) ;
- `photos` : un `FileType` avec plusieurs fichiers, **5 au maximum** (`MAX_PHOTOS`). Chaque fichier doit être une vraie **image** (contrainte `Image`) de 10 Mo maximum, en JPEG, PNG ou WebP.

**Sert à :** une ligne de la collection `books`. Le template `book/_book_entry.html.twig` l'affiche.

### `src/Form/RegistrationFormType.php`
**Contient** :
- `username` et `email` (les règles sont sur l'entité `User`) ;
- `agreeTerms` : case à cocher non stockée (`mapped: false`), qui doit être cochée (`IsTrue`) ;
- `plainPassword` : non stocké tel quel (`mapped: false`), obligatoire, 4096 caractères maximum (protection contre les mots de passe géants), et **`PasswordStrength`**, qui calcule la robustesse réelle du mot de passe.

**Sert à :** la page `/register`. Le contrôleur hache `plainPassword` avant de l'enregistrer.

### `src/Form/ProfileType.php`
**Contient** `username`, `avatar` (fichier image de 2 Mo maximum, non lié à l'entité) et `removeAvatar` (case « Supprimer ma photo »).
**Sert à :** le premier bloc de la page « Mon profil ».

### `src/Form/ChangePasswordType.php`
**Contient** `currentPassword` (contrainte **`UserPassword`** : il doit correspondre au mot de passe actuel) et `newPassword` (un `NewPasswordType`).
**Sert à :** changer son mot de passe depuis le profil. On redemande l'ancien pour qu'une session laissée ouverte ne suffise pas à prendre le contrôle du compte.

### `src/Form/NewPasswordType.php`
**Contient** un type **réutilisable**, enfant de `RepeatedType` : le mot de passe est saisi **deux fois**, les deux doivent être identiques, et il doit être robuste (`PasswordStrength`).
**Sert à :** éviter de dupliquer les règles. Il est utilisé dans `ChangePasswordType` et dans `ResetPasswordFormType`.

### `src/Form/DeleteAccountType.php`
**Contient** `currentPassword` avec la contrainte `UserPassword`.
**Sert à :** confirmer la suppression du compte avec son mot de passe, parce que l'action est irréversible.

### `src/Form/ExchangeMessageType.php`
**Contient** `content` : obligatoire, 2000 caractères maximum.
**Sert à :** le champ d'envoi de message dans la conversation d'un échange.

### `src/Form/CommentType.php`
**Contient** `content` : obligatoire, 3 à 1000 caractères (espaces retirés autour), avec un message d'erreur unique et un message CSRF en français.
**Sert à :** le formulaire d'avis sous une annonce. Affiché par `AnnouncementController::show()`, traité par `CommentController::add()` : le composant Form vérifie le jeton CSRF et les contraintes.

### `src/Form/ExchangeRequestType.php`
**Contient** `message` : facultatif, 2000 caractères maximum.
**Sert à :** le petit mot envoyé avec une demande d'échange. Affiché sur la page de l'annonce, traité par `ExchangeController::request()`.

### `src/Form/ResetPasswordRequestFormType.php`
**Contient** `email` : obligatoire et au format email.
**Sert à :** l'étape 1 de « mot de passe oublié », où l'on saisit son adresse.

### `src/Form/ResetPasswordFormType.php`
**Contient** `newPassword` (un `NewPasswordType`).
**Sert à :** l'étape 3 de « mot de passe oublié », où l'on choisit le nouveau mot de passe.

---

## 10. `src/Security` : connexion et droits

### `src/Security/LoginFormAuthenticator.php`
**Contient** l'authentificateur du formulaire de connexion :
- `authenticate()` lit `email`, `password` et `_csrf_token` dans la requête POST de `/login`. Il crée un `Passport` contenant :
  - un `UserBadge` : l'utilisateur est retrouvé par son email ;
  - des `PasswordCredentials` : le mot de passe est comparé à son hash ;
  - un `CsrfTokenBadge('authenticate')` : le jeton est vérifié.

  Il garde aussi l'email en session, pour pré-remplir le champ en cas d'erreur.
- `onAuthenticationSuccess()` redirige vers la page demandée avant la connexion, sinon vers l'accueil.

**Sert à :** brancher **ta** page de connexion sur le système de sécurité de Symfony. Il est déclaré dans `security.yaml` (`custom_authenticator`). La limite de 5 essais par minute est appliquée par le pare-feu, avant même ce code.

### `src/Security/UserChecker.php`
**Contient** `checkPreAuth()` : si le compte a un `deletedAt` ou un `inactivatedAt`, la connexion est refusée avec le message « Ce compte est désactivé. ».
**Sert à :** empêcher un compte banni ou supprimé de se connecter, **même avec le bon mot de passe**. Il est déclaré dans `security.yaml` (`user_checker`).

### `src/Security/Voter/ExchangeVoter.php`  ⭐
**Contient** les droits sur un échange. Les constantes sont `VIEW`, `MESSAGE`, `ACCEPT`, `REFUSE`, `COMPLETE` et `CANCEL`, et `voteOnAttribute()` renvoie vrai ou faux :

| Action | Règle |
|---|---|
| VIEW | vendeur **ou** demandeur |
| MESSAGE | vendeur ou demandeur, **et** échange ouvert |
| ACCEPT / REFUSE | vendeur, **et** statut `pending` |
| COMPLETE | vendeur, **et** statut `accepted` |
| CANCEL | demandeur si l'échange est ouvert, **ou** vendeur si `accepted` |

**Sert à :** les contrôleurs écrivent `#[IsGranted(ExchangeVoter::VIEW, subject: 'exchange')]` ou `denyAccessUnlessGranted(...)`, et Twig écrit `is_granted('EXCHANGE_ACCEPT', exchange)` pour afficher ou non un bouton. Si quelqu'un tape l'URL de l'échange d'un autre, il reçoit une **403**. La règle est écrite **une seule fois** et réutilisée partout.

### `src/Security/Voter/AnnouncementVoter.php`
**Contient** :
- `EDIT` : le propriétaire, si l'annonce est en ligne et **disponible** (on ne modifie pas une annonce réservée) ;
- `DEACTIVATE` : le propriétaire **ou un admin**, si l'annonce est en ligne et **pas réservée** (il faut d'abord terminer ou annuler l'échange en cours).

**Sert à :** protéger la modification et le retrait d'une annonce, et la suppression de photos. Il décide aussi quels boutons afficher (« Modifier », « Retirer »).

---

## 11. `src/Service` et `src/Exception` : la logique métier

> **Pourquoi des services ?** Pour que les contrôleurs restent courts et que la logique soit **réutilisable et testable**. Par exemple, `ExchangeManager::refuse()` est appelé par le bouton « Refuser », mais aussi par le retrait d'une annonce et par la suppression d'un compte. La logique est écrite une seule fois.

### `src/Service/ExchangeManager.php`  ⭐⭐
**Contient** toute la **logique des échanges** :
- **`request($announcement, $requester, $text)`** :
  1. refuse si c'est ta propre annonce, ou si elle n'est plus disponible (`ExchangeException`) ;
  2. crée l'`Exchange` et le premier message (avec un texte par défaut si le champ est vide) ;
  3. enregistre (`flush`) ;
  4. prévient le vendeur par email.
- **`sendMessage($exchange, $sender, $content)`** : refuse si l'échange est clos, ajoute le message et enregistre. Anti-spam : un email part seulement quand la personne « prend la parole », c'est-à-dire quand le message précédent venait de l'autre.
- **`accept()`** : vérifie que l'échange est `pending` et l'annonce `available`, puis :
  1. passe l'échange en `accepted` ;
  2. passe l'annonce en `reserved` ;
  3. ajoute le message automatique « ✓ Demande acceptée » ;
  4. **refuse automatiquement les autres demandes en attente** sur la même annonce ;
  5. envoie les emails : au demandeur accepté, et aux demandeurs refusés.
- **`refuse()`** : `pending` → `refused`.
- **`complete()`** : `accepted` → `completed`, enregistre la date de fin et passe l'annonce en `completed`.
- **`cancel()`** : `pending` ou `accepted` → `cancelled`. Si l'échange était accepté, **l'annonce redevient disponible**.
- **`transition()`** (privée) : **le verrou contre les doubles clics**. Elle :
  1. ouvre une transaction (`beginTransaction`) ;
  2. relit l'annonce, puis l'échange, avec `LockMode::PESSIMISTIC_WRITE` (en SQL, `SELECT … FOR UPDATE`) : une deuxième requête sur la même annonce **attend** que la première ait fini ;
  3. applique le changement, puis `flush` et `commit`.

  En cas d'erreur : `rollback`, et l'exception est relancée. L'annonce est toujours verrouillée avant l'échange, dans le même ordre, pour éviter les interblocages (*deadlocks*).
- `assertStatus()` lance une `ExchangeException` si le statut n'est pas dans la liste autorisée. `lastMessage()` et `addMessage()` sont des aides internes.

**Sert à :** c'est le **cœur métier** de l'app. Les **droits** (qui peut le faire ?) sont vérifiés avant, par `ExchangeVoter` dans le contrôleur. Ici, on vérifie que l'action est **possible** (le bon statut). Les emails partent **après** l'enregistrement, pour ne jamais annoncer un changement qui aurait échoué.

### `src/Service/ExchangeNotifier.php`
**Contient** les constantes d'événements (`REQUESTED`, `ACCEPTED`, `REFUSED`, `RESERVED_FOR_SOMEONE_ELSE`, `COMPLETED`, `CANCELLED`, `MESSAGE`) et un objet d'email pour chacun. Sa méthode `notify($exchange, $actor, $event, $excerpt)` :
1. trouve **l'autre participant** (`otherParticipant()`) ;
2. n'écrit pas si son compte est supprimé ou désactivé ;
3. construit un `TemplatedEmail` avec `emails/exchange_notification.html.twig` et un extrait du message (300 caractères maximum) ;
4. l'envoie. Si l'envoi échoue, l'erreur est seulement **notée dans les logs** (`logger->warning`) : un email raté ne doit pas annuler une action déjà enregistrée.

**Sert à :** prévenir par email. En dev, les emails sont visibles dans Mailpit (http://localhost:8025).

### `src/Service/AnnouncementPublisher.php`  ⭐
**Contient** :
- **`publish($seller, $data)`** : crée l'`Announcement`, puis un `Book` pour chaque élément de `$data['books']` (avec ses photos), puis fait **un seul `flush`**.
- **`update($announcement, $data)`** : met à jour l'annonce. Les livres sont associés **par position** : les premiers sont modifiés, les nouveaux sont créés, ceux en trop sont **désactivés** (jamais supprimés).
- `toFormData($announcement)` : transforme l'annonce en tableau pour **pré-remplir** le formulaire de modification. Pour un livre seul dont l'annonce porte le même titre, le champ titre est laissé vide.
- **`deactivate($announcement)`** : refuse si l'annonce est réservée (`AnnouncementException`). Sinon, elle **refuse les demandes en attente au nom du vendeur** (avec `ExchangeManager::refuse`, pour que l'email parte bien vers le demandeur même quand c'est un admin qui retire l'annonce) et remplit `inactivatedAt` (soft delete).
- `applyData()` : titre (pris du livre si vide), description, type et prix (`null` pour un don, sinon formaté avec 2 décimales).
- `createBook()` et `fillBook()` : remplissent un livre et ajoutent ses nouvelles photos avec `BookPhotoUploader`.
- `activeBooks()` : les livres en ligne de l'annonce, dans l'ordre de création.

**Sert à :** toute la logique « annonce » appelée par `BookController::new`, et par `AnnouncementController::edit` et `deactivate`.

### `src/Service/BookPhotoUploader.php`
**Contient** `attach($book, $file)` : enregistre le fichier avec `ImageStorage` (dans le dossier `books`), crée une `BookPage` avec l'URL et le bon numéro d'ordre, puis l'ajoute au livre.
**Sert à :** relier « un fichier envoyé » à « une photo de livre en base ».

### `src/Service/ImageStorage.php`
**Contient** :
- `store($file, $folder)` : génère un nom **aléatoire** (`bin2hex(random_bytes(12))`) et une extension devinée depuis le **contenu réel** du fichier (`guessExtension()`), puis déplace le fichier dans `public/uploads/{folder}/` et renvoie l'URL `/uploads/{folder}/xxx.jpg`.
- `delete($url)` : supprime le fichier du disque, avec deux garde-fous. L'URL doit commencer par `/uploads/`, et elle ne doit pas contenir `..` : impossible de remonter dans les dossiers pour effacer un autre fichier (attaque *path traversal*).

**Sert à :** stocker les photos de livres et les avatars en sécurité. On ne fait **jamais confiance** au nom ni à l'extension envoyés par le navigateur.

### `src/Service/AccountManager.php`
**Contient** :
- `updateProfile($user, $avatar, $removeAvatar)` : remplace l'avatar (en supprimant l'ancien fichier) ou le retire, puis enregistre.
- `changePassword($user, $plainPassword)` : hache le nouveau mot de passe et l'enregistre.
- **`delete($user)`**, la **suppression RGPD** en 4 étapes :
  1. les échanges en cours : une demande **reçue** en attente est **refusée**, les autres sont **annulées** ;
  2. les annonces en ligne sont **retirées** ;
  3. la wishlist est désactivée ;
  4. le compte est **anonymisé** : email `supprime-{id}@bookshare.invalid`, pseudo `supprime-{id}`, avatar supprimé du disque, rôles vidés, mot de passe `!` (aucun hash ne peut correspondre), et `deletedAt` rempli.

**Sert à :** la page « Mon profil ». La ligne `user` n'est pas supprimée, parce que les messages et échanges des **autres** utilisateurs en dépendent (clés étrangères). Mais plus aucune donnée personnelle n'y reste.

### `src/Service/AccountMailer.php`
**Contient** :
- `sendEmailConfirmation($user)` : génère un **lien signé et daté** avec `VerifyEmailHelper` (impossible à fabriquer sans `APP_SECRET`) et envoie `emails/confirm_email.html.twig` ;
- `sendResetPassword($user, $token)` : envoie `emails/reset_password.html.twig` avec le lien de réinitialisation ;
- `send()` (privée) : construit le `TemplatedEmail` (expéditeur `app.mailer_from`, destinataire, objet suivi de « · BookShare »).

**Sert à :** les emails liés au compte.

### `src/Service/WishlistManager.php`
**Contient** `toggle($user, $book)`, qui :
- refuse si c'est ton propre livre (`WishlistException`) ;
- crée la ligne si elle n'existe pas ;
- sinon, la **désactive** si elle est active, ou la **réactive** si elle était désactivée.

Elle renvoie `true` si le livre a été ajouté, `false` s'il a été retiré.
**Sert à :** le bouton ♥. On réactive l'ancienne ligne au lieu d'en créer une nouvelle, parce que la contrainte d'unicité (user, book) l'impose.

### `src/Exception/WishlistException.php`
**Contient** une classe vide qui hérite de `\DomainException`.
**Sert à :** même principe qu'`ExchangeException`, pour la wishlist (« Tu ne peux pas ajouter ton propre livre »). `WishlistController` l'attrape et affiche le message.

### `src/Exception/ExchangeException.php`
**Contient** une classe vide qui hérite de `\DomainException`.
**Sert à :** signaler une **règle métier** non respectée sur un échange (« Cette annonce est déjà réservée »…). Le contrôleur l'attrape (`catch (ExchangeException $e)`) et affiche `$e->getMessage()` dans un message flash rouge.

### `src/Exception/AnnouncementException.php`
**Contient** la même chose, pour les annonces (« Cette annonce est réservée : termine ou annule l'échange en cours… »).
**Sert à :** distinguer une **erreur métier normale**, dont le message est affiché à l'utilisateur, d'un vrai bug, qui donnerait une erreur 500.

---

## 12. `src/Controller` : les pages et actions

> Un contrôleur hérite d'`AbstractController`. Chaque méthode publique précédée de `#[Route('/chemin', name: 'nom_route')]` est une page ou une action. Les arguments sont **injectés** automatiquement :
> - les services (`AnnouncementRepository $announcements`…) ;
> - `Request $request` ;
> - `#[CurrentUser] User $user`, l'utilisateur connecté ;
> - une entité tirée de l'URL : avec `Exchange $exchange` et `{id}` dans la route, Doctrine fait un `find($id)` tout seul, et renvoie une 404 s'il ne trouve rien.
>
> `#[IsGranted('ROLE_USER')]` exige d'être connecté.

### `src/Controller/HomeController.php`
**Contient** `index()`, sur la route `/` (`app_home`) : charge les 6 dernières annonces, leurs livres et 3 compteurs (annonces, livres et membres actifs).
**Sert à :** la page d'accueil (`templates/home/index.html.twig`).

### `src/Controller/AnnouncementController.php`  ⭐
**Contient** :
- **`index()`** sur `/announcements` (`announcement_index`) : `AnnouncementSearch::fromRequest()`, puis `searchActive()` avec 12 annonces par page (`PER_PAGE`). Elle transmet à la vue les livres des annonces, la liste des genres, la page courante, le nombre de pages et le total.
- **`show($id)`** sur `/announcements/{id}` (`announcement_show`) :
  - un **admin** peut voir une annonce désactivée, les autres reçoivent une 404 ;
  - elle charge les livres, les commentaires, la demande existante de l'utilisateur connecté (pour afficher « Voir ma demande ») et les livres déjà dans sa wishlist ;
  - pour un pack, `buildLotSummary()` calcule le résumé : nombre de livres, auteurs, genres, nombre de livres par état.
- **`mine()`** sur `/announcements/mine` (`announcement_mine`, connecté) : toutes mes annonces, retirées comprises, avec le nombre de demandes en attente.
- **`edit()`** sur `/announcements/{id}/edit` : `#[IsGranted(AnnouncementVoter::EDIT)]`. Le formulaire est pré-rempli avec `toFormData()`, et `update()` est appelé si le formulaire est valide. Elle réutilise le template `book/new.html.twig`.
- **`deactivate()`** sur `/announcements/{id}/deactivate` (POST uniquement) : le voter `DEACTIVATE`, puis le jeton CSRF `announcement_deactivate_{id}`, puis `AnnouncementPublisher::deactivate()`. Une `AnnouncementException` attrapée devient un message flash d'erreur.

**Sert à :** la consultation, la recherche et la gestion des annonces.

### `src/Controller/BookController.php`
**Contient** :
- **`new()`** sur `/books/new` (`book_new`, connecté) :
  1. **email confirmé obligatoire**, sinon un message flash et une redirection ;
  2. le formulaire `BookPublicationType` ;
  3. s'il est valide : `AnnouncementPublisher::publish()`, un message flash (« Ton pack de 3 livres a bien été publié »), puis la **redirection vers l'annonce** (le principe Post/Redirect/Get, pour éviter un double envoi si on recharge la page).
- **`deletePhoto()`** sur `/books/photos/{id}/delete` (POST) : vérifie le voter `EDIT` de l'annonce et le jeton CSRF, met `inactivatedAt` sur la `BookPage`, puis **supprime le fichier du disque** avec `ImageStorage::delete()`.

**Sert à :** publier, et supprimer une photo pendant la modification d'une annonce.

### `src/Controller/ExchangeController.php`  ⭐
**Contient** (toute la classe exige d'être connecté) :
- `TRANSITIONS` : un tableau qui associe chaque action (`accept`, `refuse`, `complete`, `cancel`) à son droit (`ExchangeVoter`), à la méthode d'`ExchangeManager` et au message de succès.
- **`index()`** sur `/exchanges` : mes échanges, envoyés et reçus.
- **`request($id)`** sur `/exchanges/request/{id}` (POST) :
  1. l'annonce doit être visible ;
  2. le jeton CSRF est vérifié ;
  3. l'email doit être confirmé ;
  4. s'il existe **déjà une demande**, on redirige vers la conversation existante ;
  5. le message doit faire 2000 caractères au maximum ;
  6. `ExchangeManager::request()` est appelé, puis on redirige vers la conversation.
- **`show()`** sur `/exchanges/{id}` (GET et POST) : `#[IsGranted(VIEW)]`. Si l'annonce a été désactivée, la conversation donne une 404. Le formulaire de message vérifie le droit `MESSAGE` (l'échange est-il encore ouvert ?), puis appelle `sendMessage()` et redirige vers `#bottom`.
- **`transition($id, $action)`** sur `/exchanges/{id}/{action}` (POST, `action` limitée par une regex à `accept|refuse|complete|cancel`) : **d'abord les droits** (403), **puis le jeton CSRF**, puis l'appel dynamique `$this->exchangeManager->{$method}(...)`.

**Sert à :** tout le parcours d'échange, côté HTTP. La logique elle-même est dans `ExchangeManager`.

### `src/Controller/CommentController.php`
**Contient** `add($id)` sur `/announcements/{id}/comments` (POST, connecté) : l'annonce doit être visible, l'**email confirmé**, le jeton CSRF `comment_{id}` valide, et le texte doit faire **entre 3 et 1000 caractères**. Le `Comment` est alors créé, et on revient sur `#comments`.
**Sert à :** publier un avis ou une question sous une annonce.

### `src/Controller/WishlistController.php`
**Contient** (connecté) :
- `index()` sur `/wishlist` : ma wishlist ;
- `toggle($id)` sur `/books/{id}/wishlist` (POST) : le livre et l'annonce doivent être actifs, le jeton CSRF `wishlist_{id}` valide. Elle appelle `WishlistManager::toggle()`, affiche un message (« ajouté » ou « retiré »), puis **revient d'où l'on vient** : la wishlist (champ caché `from=wishlist`) ou l'annonce, sur l'ancre `#book-12`.

**Sert à :** le bouton ♥.

### `src/Controller/ProfileController.php`
**Contient** :
- `show($username)` sur `/users/{username}` : le **profil public** d'un membre (ses annonces en ligne et son nombre d'échanges terminés). Une 404 si le membre est inconnu, désactivé ou supprimé.
- **`edit()`** sur `/profile` (connecté) : **trois formulaires indépendants** sur la même page :
  1. `ProfileType` → `AccountManager::updateProfile()`. Si le formulaire est invalide, `$em->refresh($user)` annule le changement en mémoire, pour que le menu n'affiche pas un pseudo refusé.
  2. `ChangePasswordType` → `AccountManager::changePassword()`.
  3. `DeleteAccountType`, qui envoie vers `/profile/delete`.

  La page renvoie le code HTTP 422 si un formulaire est invalide (une bonne pratique pour les formulaires en erreur).
- **`delete()`** sur `/profile/delete` (POST) : vérifie le mot de passe, appelle `AccountManager::delete()`, déconnecte l'utilisateur (`$security->logout(false)`) et redirige vers l'accueil.

**Sert à :** le profil public, et la gestion de son compte.

### `src/Controller/RegistrationController.php`
**Contient** `register()` sur `/register` :
1. si l'utilisateur est déjà connecté, on le redirige vers l'accueil ;
2. le formulaire `RegistrationFormType` ;
3. s'il est valide :
   - le mot de passe est **haché** (`UserPasswordHasherInterface`) ;
   - la date d'acceptation des CGU est enregistrée ;
   - l'utilisateur est enregistré en base ;
   - l'**email de confirmation** est envoyé (`AccountMailer`) ;
   - l'utilisateur est **connecté automatiquement** (`$security->login(...)`).

**Sert à :** créer un compte. Le compte existe tout de suite, mais `isVerified = false` jusqu'au clic sur le lien reçu par email.

### `src/Controller/VerifyEmailController.php`
**Contient** :
- `verify()` sur `/verify/email` : le lien reçu par email. Il retrouve l'utilisateur par l'`id` passé dans l'URL, puis `validateEmailConfirmationFromRequest()` vérifie la **signature** et la date d'expiration. Si tout est bon, `isVerified = true`. Ça marche même sans être connecté (par exemple depuis un autre appareil).
- `resend()` sur `/verify/resend` (POST, connecté, jeton CSRF `verify_resend`) : renvoie l'email. C'est le bouton du bandeau jaune affiché en haut des pages.

**Sert à :** confirmer l'adresse email. Sans confirmation, on ne peut ni publier, ni faire de demande, ni commenter.

### `src/Controller/SecurityController.php`
**Contient** :
- `login()` sur `/login` : affiche le formulaire avec la dernière erreur et le dernier email saisi (`AuthenticationUtils`). Si l'utilisateur est déjà connecté, il est redirigé vers l'accueil.
- `logout()` sur `/logout` : **vide**. Elle lance une exception si on y arrive, parce que le pare-feu intercepte la requête avant.

**Sert à :** la page de connexion. La **vérification** du mot de passe est faite par `LoginFormAuthenticator`, pas ici.

### `src/Controller/ResetPasswordController.php`
**Contient** le « mot de passe oublié » en 3 étapes (le `ResetPasswordControllerTrait` fournit les méthodes de session) :
1. `request()` sur `/reset-password` : on saisit son email. Si le compte existe, un jeton est généré et envoyé. **La réponse est toujours la même**, que l'adresse existe ou non (un faux jeton est créé sinon) : on ne peut pas découvrir qui est inscrit. Si les demandes sont trop rapprochées, aucun email ne part, sans le dire.
2. `checkEmail()` sur `/reset-password/check-email` : la page « Vérifie ta boîte mail ».
3. `reset($token)` sur `/reset-password/reset/{token}` : le jeton est rangé **en session**, puis retiré de l'URL (redirection), pour qu'il ne fuie pas dans l'historique. Il est ensuite validé (expiré ou déjà utilisé, on recommence). Le nouveau mot de passe est haché, et le jeton est **supprimé** (usage unique).

**Sert à :** récupérer son compte de façon sécurisée.

### `src/Controller/.gitignore`
Fichier vide qui garde le dossier dans Git.

### `src/Controller/Admin/DashboardController.php`  ⭐
**Contient** :
- `#[AdminDashboard(routePath: '/admin')]` et `#[IsGranted('ROLE_ADMIN')]` ;
- `index()` : le tableau de bord avec 6 compteurs (utilisateurs, annonces, livres, échanges, messages, commentaires), rendu par `templates/admin/dashboard.html.twig` ;
- `configureDashboard()` : le titre « Administration » ;
- **`configureActions()`** : **`disable(Action::DELETE, Action::BATCH_DELETE)`**. Plus aucun bouton « Supprimer » dans tout l'admin. On désactive avec la date `inactivatedAt`, comme partout dans l'app ;
- `configureMenuItems()` : le menu de gauche (Utilisateurs, Catalogue, Activité, Retour au site).

**Sert à :** le point d'entrée du back-office EasyAdmin.

### `src/Controller/Admin/UserCrudController.php`
**Contient** les champs affichés (id, pseudo, email, rôles sous forme de cases à cocher Utilisateur/Administrateur, email vérifié, date d'inscription), et la désactivation de l'action **NEW** : un compte se crée par `/register`, parce que le mot de passe doit être haché.
**Sert à :** gérer les utilisateurs, par exemple donner le rôle admin ou marquer un email comme vérifié.

### `src/Controller/Admin/AnnouncementCrudController.php`
**Contient** les champs titre, vendeur, type, statut, prix (`MoneyField` en euros), description, date de publication (non modifiable) et **`inactivatedAt`**, avec l'aide « Renseigne une date pour retirer l'annonce, vide pour la réactiver ».
**Sert à :** modérer les annonces.

### `src/Controller/Admin/BookCrudController.php`
**Contient** les champs titre, auteur, ISBN, genre, état, annonce et `inactivatedAt`.
**Sert à :** gérer les livres.

### `src/Controller/Admin/ExchangeCrudController.php`
**Contient** les champs annonce, demandeur, statut (libellés venant de `ExchangeStatus::label()`), date de demande (non modifiable) et date de fin.
**Sert à :** consulter et corriger les échanges.

### `src/Controller/Admin/BookPageCrudController.php`, `CommentCrudController.php`, `MessageCrudController.php`, `WishlistCrudController.php`
**Contiennent** seulement `getEntityFqcn()`, qui indique l'entité gérée. EasyAdmin devine les champs tout seul.
**Servent à :** consulter et modifier les photos, les commentaires, les messages et les wishlists depuis l'admin.

---

## 13. `templates/` : les vues Twig (le HTML)

> **Twig en 30 secondes :**
> - `{{ variable }}` affiche une valeur, **échappée automatiquement** : du HTML tapé par un utilisateur ne s'exécute jamais (protection XSS).
> - `{% if %}` et `{% for %}` sont la logique ; `{# … #}` est un commentaire.
> - `{% extends 'base.html.twig' %}` hérite du gabarit commun, et `{% block body %}` remplit une zone de ce gabarit.
> - `{% include %}` insère un morceau de template ; `{% import … as ui %}` charge des **macros**, c'est-à-dire des fonctions qui produisent du HTML.
> - `path('nom_route', {id: 3})` génère une URL ; `is_granted('EXCHANGE_ACCEPT', exchange)` interroge un Voter ; `csrf_token('xxx')` crée un jeton CSRF ; `app.user` est l'utilisateur connecté.
>
> Par convention, un fichier qui commence par `_` est un **morceau** inclus dans d'autres pages, pas une page complète.

### `templates/base.html.twig`  ⭐
**Contient** le **gabarit commun** à toutes les pages :
- le `<head>` : la meta description, les polices Google (Fraunces et Inter), le favicon dessiné en SVG, et **`{{ importmap('app') }}`**, qui charge tout le CSS et le JS ;
- `<body data-controller="reveal">` : les animations d'apparition ;
- le **header** et le menu, avec le contrôleur `nav` pour le menu mobile. Le lien actif est calculé d'après le nom de la route. Si l'utilisateur est connecté : Mes annonces, Mes échanges, Wishlist, son avatar, « + Publier », « Déconnexion » (un **formulaire POST avec jeton CSRF**) et « Admin » si `ROLE_ADMIN`. Sinon : Connexion et Rejoindre ;
- le **bandeau « Confirme ton adresse »** si `app.user.verified` est faux, avec un bouton « Renvoyer le lien » ;
- les **messages flash** (succès, erreur, avertissement), avec le contrôleur `flash` ;
- `{% block body %}`, que chaque page remplit ;
- le footer ;
- la boîte de dialogue `<dialog id="confirm-dialog">`, **unique**, utilisée par le contrôleur `confirm`.

**Sert à :** ne pas répéter le header, le footer et le menu dans chaque page.

### `templates/_partials/ui.html.twig`  ⭐
**Contient** les **macros** réutilisées partout (`{% import '_partials/ui.html.twig' as ui %}`) :
- `ui.avatar(user)` : la photo de profil, ou un rond avec les initiales ;
- `ui.user_link(user)` : le pseudo cliquable vers le profil public ;
- `ui.cover(title, author, seed)` : une **couverture de livre dessinée en CSS**, dont la couleur est choisie d'après un nombre (`tone(seed)`), quand il n'y a pas de photo ;
- `ui.photo(url, …)` : la vraie photo posée **au-dessus** d'une couverture générée. Si l'image ne charge pas, le contrôleur `photo` la masque et la couverture reste visible ;
- `ui.cover_for(announcement, books)` : la couverture d'une annonce, avec une **pile** de couvertures pour un pack ;
- `ui.price(announcement)` : « Gratuit » ou le prix formaté ;
- `ui.type_badge`, `ui.announcement_status`, `ui.exchange_status` : les badges colorés, qui utilisent `label()` et `color()` des enums ;
- `ui.condition(condition)` : la jauge d'état sur 5 barres, avec `level()` ;
- `ui.confirm(message, button)` : les attributs `data-controller="confirm"…` à ajouter à un `<form>` pour demander une confirmation ;
- `ui.shelf(rows)` : l'étagère décorative de l'accueil et des pages de connexion.

**Sert à :** écrire un composant une seule fois et l'utiliser partout, comme une fonction en PHP.

### `templates/home/index.html.twig`
**Contient** la page d'accueil, en plusieurs sections :
1. le **hero** : le titre « Donne une seconde vie à tes livres. », une barre de recherche (formulaire GET vers `announcement_index`), les boutons, les **3 compteurs** et l'étagère décorative ;
2. « Trois étapes, zéro prise de tête » : comment ça marche ;
3. « Dernières annonces » : les 6 cartes (`announcement/_card.html.twig`) ;
4. un appel final : « Ta bibliothèque déborde ? », avec un texte différent selon que l'utilisateur est connecté ou non.

**Sert à :** la page `/`.

### `templates/announcement/index.html.twig`  ⭐
**Contient** la page **Annonces** :
- le titre « Toutes les annonces » ou « Résultats pour « harry » », avec le nombre de résultats ;
- **un seul formulaire GET** qui regroupe la barre de recherche (`q`) et les filtres :
  - type, avec `enum_cases('App\\Enum\\AnnouncementType')` ;
  - genre, avec la liste venant de `findGenres()` ;
  - état ;
  - prix max ;
  - tri, avec `constant('App\\Model\\AnnouncementSearch::SORTS')` ;
  - « disponibles uniquement ».

  Les valeurs restent sélectionnées après la recherche. Un lien « Réinitialiser » apparaît si un filtre est actif ;
- la grille de cartes, ou un message « aucune annonce » (avec un lien pour publier) ;
- la **pagination** (précédent, « page X sur Y », suivant), qui garde les filtres dans l'URL.

**Sert à :** la recherche. Tout est dans l'URL, donc on peut partager ou recharger une recherche.

### `templates/announcement/_card.html.twig`
**Contient** la **carte** d'une annonce : la couverture ou la pile de couvertures, le prix, les badges (type, « Pack · 3 livres », statut si elle n'est pas disponible), le titre, les 3 premiers livres (titre et auteur) avec « + N autres », et un extrait de la description. Tout est cliquable vers `announcement_show`.
**Sert à :** elle est incluse dans l'accueil, la liste des annonces et le profil public. Une seule source pour l'affichage d'une carte.

### `templates/announcement/show.html.twig`  ⭐
**Contient** le **détail d'une annonce** :
- la **colonne gauche** :
  - la **galerie** de toutes les photos (contrôleur `gallery`) ;
  - le prix et les badges ;
  - le vendeur ;
  - les actions :
    - le **propriétaire** voit « Modifier » (si `is_granted('ANNOUNCEMENT_EDIT')`), « Retirer » (`_deactivate_form`) et un lien vers ses échanges ;
    - un **utilisateur connecté** voit le **formulaire de demande d'échange** (un message facultatif, POST vers `exchange_request`, jeton CSRF `exchange_request_{id}`), ou « Voir ma demande » s'il en a déjà fait une ;
    - un **visiteur** voit « Connecte-toi » ;
- la **colonne droite** :
  - le titre ;
  - le résumé du pack (auteurs, genres, nombre de livres par état) ;
  - la description ;
  - la liste des livres, chacun avec ses infos, sa jauge d'état, ses photos et son **bouton ♥** (`wishlist/_toggle.html.twig`) ;
- la section **« Questions & avis »** : les commentaires (le vendeur est mis en évidence), puis le formulaire d'ajout (3 à 1000 caractères, jeton CSRF `comment_{id}`) si l'utilisateur est connecté ;
- un bandeau pour l'admin si l'annonce est désactivée.

**Sert à :** la page `/announcements/{id}`.

### `templates/announcement/mine.html.twig`
**Contient** « Mes annonces » : la liste de toutes mes annonces, avec la miniature, le nombre de livres, la date, le badge « N demandes en attente » (lien vers mes échanges), le statut, le prix, et les boutons **Modifier** et **Retirer** (affichés selon les voters). Les annonces retirées sont grisées.
**Sert à :** la page `/announcements/mine`.

### `templates/announcement/_deactivate_form.html.twig`
**Contient** le bouton « Retirer l'annonce » : un formulaire POST vers `announcement_deactivate`, avec le jeton CSRF `announcement_deactivate_{id}` et la confirmation (`ui.confirm`). Il ne s'affiche que si `is_granted('ANNOUNCEMENT_DEACTIVATE', announcement)`.
**Sert à :** le même bouton est réutilisé sur la page de l'annonce.

### `templates/book/new.html.twig`  ⭐
**Contient** le formulaire **Publier** et aussi **Modifier** : la variable `announcement` n'est définie qu'en modification, ce qui change les titres et les boutons.
- `form_start(form, {attr: {'data-controller': 'book-form', 'data-book-form-prototype-value': prototype_html ~ '', …}})` : le **prototype** d'un livre (le HTML de `_book_entry` avec `__name__` à la place de l'index) est passé au JavaScript dans un attribut. Le `~ ''` convertit le HTML en simple texte, pour qu'il soit échappé **une seule fois** (c'était le bug du bouton « Ajouter un livre »).
- La section 1, « L'annonce » : titre, type (`data-action="book-form#syncPrice"` : le prix est désactivé pour un don), prix et description.
- La section 2, « Les livres » : la liste (`data-book-form-target="list"`), chaque entrée incluse depuis `_book_entry`, et le bouton « + Ajouter un livre au pack ».

**Sert à :** les pages `/books/new` et `/announcements/{id}/edit`.

### `templates/book/_book_entry.html.twig`
**Contient** **un livre** du formulaire : l'en-tête « Livre N » avec un bouton « Retirer » (`book-form#remove`), les champs titre, auteur, genre, ISBN, état et photos. En modification, il affiche aussi les **photos existantes**, chacune avec un bouton « Supprimer » qui envoie vers `book_page_delete` (avec l'attribut `formaction`, parce qu'on ne peut pas imbriquer deux `<form>` en HTML).
**Sert à :** il sert à la fois pour les livres affichés par le serveur et pour le prototype utilisé par le JavaScript.

### `templates/exchange/index.html.twig`
**Contient** « Mes échanges » : des onglets « Tous / Reçus / Envoyés » (contrôleur `tabs`, sans recharger la page), puis une carte par échange (l'autre personne, l'annonce, le badge de statut, la date) avec un lien vers la conversation.
**Sert à :** la page `/exchanges`.

### `templates/exchange/show.html.twig`  ⭐
**Contient** la **conversation** :
- les messages groupés par jour (`lastDay`), mes messages à droite et ceux de l'autre à gauche, avec le contrôleur `chat` (défilement vers le bas, Entrée pour envoyer) ;
- le formulaire d'envoi, seulement si `exchange.status.isOpen()` ;
- la colonne de droite : l'annonce, le prix, puis **les actions**. Un tableau `actions` liste les 4 boutons possibles (accepter, terminer, refuser, annuler), et `actions|filter(a => is_granted(a.right, exchange))` **ne garde que ceux autorisés par `ExchangeVoter`**. Chacun est un formulaire POST vers `exchange_transition`, avec le jeton CSRF `exchange_{action}_{id}` et, sauf pour « Accepter », une confirmation.

**Sert à :** la page `/exchanges/{id}`. Le voter décide **à la fois** ce qui est affiché (Twig) et ce qui est autorisé (contrôleur).

### `templates/wishlist/index.html.twig`
**Contient** « Ma wishlist » : une carte par livre (couverture, titre, auteur, annonce, vendeur, prix) avec un bouton ♥ pour retirer (`from: 'wishlist'`), ou un message si la liste est vide.
**Sert à :** la page `/wishlist`.

### `templates/wishlist/_toggle.html.twig`
**Contient** le **bouton ♥** : un formulaire POST vers `wishlist_toggle` avec le jeton CSRF `wishlist_{id}`, un champ caché `from` (optionnel), et ♥ ou ♡ selon `active`, avec `aria-pressed` et un texte caché pour les lecteurs d'écran.
**Sert à :** il est réutilisé sur la page de l'annonce et dans la wishlist.

### `templates/security/login.html.twig`
**Contient** la page **Connexion** : une citation et l'étagère à gauche, le formulaire à droite (email pré-rempli avec `last_username`, mot de passe, et le champ caché **`_csrf_token`** `csrf_token('authenticate')` avec `data-controller="csrf-protection"`), puis les liens « Mot de passe oublié ? » et « Inscris-toi ». Le message d'erreur s'affiche si `error` est défini.
**Sert à :** la page `/login`. Le formulaire est envoyé en POST vers `/login`, où `LoginFormAuthenticator` le traite.

### `templates/registration/register.html.twig`
**Contient** le formulaire **Créer un compte** (pseudo, email, mot de passe, acceptation des conditions), affiché avec `form_row`.
**Sert à :** la page `/register`.

### `templates/profile/edit.html.twig`
**Contient** « Mon profil » en 3 blocs :
1. « Informations publiques » : pseudo et avatar (aperçu, envoi, case « supprimer »), avec un lien vers mon profil public ;
2. « Mot de passe » : l'ancien, puis le nouveau deux fois ;
3. « Supprimer mon compte » : une explication de ce qui sera fait, le mot de passe, et la confirmation par la boîte `<dialog>`.

Chaque bloc a son propre `form_start`.
**Sert à :** la page `/profile`.

### `templates/user/show.html.twig`
**Contient** le **profil public** : l'avatar, le pseudo, la date d'inscription, le nombre d'échanges terminés, un lien « Modifier mon profil » si c'est moi, et les cartes de ses annonces en ligne.
**Sert à :** la page `/users/{username}`.

### `templates/reset_password/request.html.twig`
**Contient** « Pas de panique » et le champ email (étape 1 du mot de passe oublié).

### `templates/reset_password/check_email.html.twig`
**Contient** « Vérifie ta boîte mail 📬 » : un message neutre (« si un compte existe… »), qui indique que le lien est valable 1 heure.

### `templates/reset_password/reset.html.twig`
**Contient** « Choisis un nouveau mot de passe » : le nouveau mot de passe, deux fois (étape 3).

### `templates/emails/_layout.html.twig`
**Contient** la mise en page commune des **emails** : un fond papier, une carte centrée, le logo BookShare et une phrase de pied de page. Les styles sont **inline** (`style="…"`), parce que les clients mail ignorent la plupart du CSS externe.
**Sert à :** un gabarit (`extends`) pour les 3 emails.

### `templates/emails/confirm_email.html.twig`
**Contient** l'email « Confirme ton adresse », avec le bouton `confirmUrl` (le lien signé) et sa durée de validité.

### `templates/emails/reset_password.html.twig`
**Contient** l'email « Réinitialise ton mot de passe », avec le lien vers `app_reset_password` et le jeton.

### `templates/emails/exchange_notification.html.twig`
**Contient** **un seul template pour toutes les notifications d'échange**. Le texte change selon `event` (`requested`, `accepted`, `refused`…), avec un extrait du message s'il y en a un, et un bouton « Voir la conversation ».
**Sert à :** les emails envoyés par `ExchangeNotifier`.

### `templates/admin/dashboard.html.twig`
**Contient** une page qui étend le gabarit d'EasyAdmin (`@EasyAdmin/page/content.html.twig`) et affiche les 6 compteurs de `DashboardController::index()`.
**Sert à :** la page d'accueil de `/admin`.

---

## 14. `assets/` : CSS et JavaScript (Stimulus)

> **Stimulus en 30 secondes :** un fichier `assets/controllers/nom_controller.js` devient le contrôleur `nom`. Dans le HTML :
> - `data-controller="nom"` branche le contrôleur sur l'élément ;
> - `data-action="click->nom#methode"` appelle une méthode (l'événement par défaut d'un bouton est le clic, d'où `nom#methode`) ;
> - `data-nom-target="x"` désigne un élément cible (`this.xTarget`) ;
> - `data-nom-truc-value="…"` passe une valeur (`this.trucValue`).
>
> Il n'y a **aucun `<script>` dans les templates** : tout le comportement est dans ces fichiers, chargés automatiquement.

### `assets/app.js`
**Contient** le point d'entrée : `import './stimulus_bootstrap.js'` (démarre Stimulus) et `import './styles/app.css'` (charge le CSS).
**Sert à :** c'est le module `app` déclaré dans `importmap.php` et chargé par `{{ importmap('app') }}`.

### `assets/stimulus_bootstrap.js`
**Contient** `startStimulusApp()`.
**Sert à :** démarrer Stimulus et **enregistrer automatiquement** tous les fichiers `*_controller.js` du dossier `controllers/`.

### `assets/controllers.json`
**Contient** des listes vides (`controllers: []`, `entrypoints: []`).
**Sert à :** déclarer les contrôleurs Stimulus fournis par des paquets externes (Symfony UX). Ton projet n'en utilise pas.

### `assets/styles/app.css`  ⭐
**Contient** **toute la feuille de style** (environ 820 lignes), organisée en sections commentées :
- `:root` : les **variables CSS** (le « design system ») :
  - les couleurs (`--paper`, `--ink`, `--green`, `--terracotta`, `--ochre`…), avec un contraste vérifié WCAG AA ;
  - les polices (`--font-display` : Fraunces ; `--font-body` : Inter) ;
  - les rayons, les ombres, la largeur du conteneur (1160 px) ;
- les sections suivantes :
  - la base et les utilitaires d'espacement (`mt-3`…) ;
  - les boutons, le header (menu « burger » sous 1100 px), les flash, les badges ;
  - les **couvertures générées** et les piles de couvertures ;
  - la galerie, les cartes d'annonces, le hero et l'étagère ;
  - la page annonces et les filtres, le détail d'une annonce, la wishlist, les commentaires ;
  - les formulaires, les pages de connexion, les échanges et le chat, « Mes annonces » ;
  - le footer, les animations d'apparition, le responsive ;
  - la boîte de dialogue, l'accessibilité (`[hidden]` gagne toujours, `.sr-only`), le profil, le bandeau de vérification, le mot de passe oublié.

**Sert à :** tout l'aspect visuel, dans l'ambiance « librairie » (papier, encre, tons sourds). Il n'y a aucun `style="…"` dans les templates : tout est ici.

### `assets/controllers/nav_controller.js`
**Contient** `toggle()`, qui ajoute ou retire la classe `is-open` sur le header et met à jour `aria-expanded`, et `close()`, pour que la touche **Échap** referme le menu.
**Sert à :** le **menu mobile** (bouton burger). Il est branché sur le `<header>` de `base.html.twig`.

### `assets/controllers/reveal_controller.js`
**Contient** un `IntersectionObserver` : chaque élément `.reveal` reçoit la classe `is-visible` quand il entre à l'écran, avec un petit décalage en cascade (variable `--d`). Il est désactivé si l'utilisateur a demandé moins d'animations (`prefers-reduced-motion`).
**Sert à :** les **animations d'apparition** au défilement. Il est branché sur `<body>`.

### `assets/controllers/flash_controller.js`
**Contient** `close()`, qui joue une animation de sortie puis supprime le message, et une fermeture **automatique après 6 secondes** pour les messages de succès (valeur `autoHide`).
**Sert à :** les **messages flash**.

### `assets/controllers/confirm_controller.js`
**Contient** `ask(event)` :
1. bloque l'envoi du formulaire ;
2. ouvre la boîte `<dialog id="confirm-dialog">` avec le message et le texte du bouton ;
3. si l'utilisateur clique sur « Confirmer », renvoie le formulaire avec `requestSubmit()`.

Si `<dialog>` n'est pas supporté par le navigateur, il utilise `window.confirm()`.
**Sert à :** demander une **confirmation** avant une action destructive (refuser, annuler, retirer, supprimer son compte). Il est activé par la macro `ui.confirm()`.

### `assets/controllers/book_form_controller.js`  ⭐
**Contient** :
- `add()` : prend le **prototype** (`prototypeValue`), remplace `__name__` par un nouvel index (à partir de 1000, pour ne jamais entrer en collision avec les livres déjà affichés), puis ajoute le livre à la liste ;
- `remove()` : retire un livre ;
- `refresh()` : renumérote « Livre 1, Livre 2… », cache « Retirer » s'il ne reste qu'un livre, et désactive « Ajouter » quand on atteint le maximum (`maxValue`) ;
- `syncPrice()` : si le type est « don », vide et désactive le champ prix.

**Sert à :** le formulaire de publication avec **plusieurs livres** (le `CollectionType` de Symfony).

### `assets/controllers/gallery_controller.js`
**Contient** `show()` : un clic sur une miniature affiche la photo en grand (`mainTarget.src`) et met à jour `aria-pressed`.
**Sert à :** la **galerie photo** de la page d'une annonce.

### `assets/controllers/photo_controller.js`
**Contient** `fail()`, déclenché par l'événement `error` de l'image (et vérifié au démarrage, au cas où l'image aurait échoué avant que Stimulus ne démarre) : il masque l'image, ou l'élément parent indiqué par `hide`.
**Sert à :** si une photo ne charge pas (fichier supprimé, hébergeur en panne), la couverture générée en dessous reste visible : jamais d'image cassée.

### `assets/controllers/chat_controller.js`
**Contient** :
- au démarrage : défilement jusqu'au **dernier message** et focus dans le champ ;
- `grow()` : la zone de texte s'agrandit avec le texte (jusqu'à 180 px) ;
- `submitOnEnter()` : **Entrée envoie**, Maj+Entrée fait un retour à la ligne.

**Sert à :** le confort de la **conversation** d'un échange.

### `assets/controllers/tabs_controller.js`
**Contient** `filter()` : marque l'onglet actif et cache les échanges dont `data-kind` ne correspond pas (`received` ou `sent`).
**Sert à :** les onglets « Tous / Reçus / Envoyés » de « Mes échanges », sans recharger la page.

### `assets/controllers/csrf_protection_controller.js`
**Contient** le code fourni par Symfony pour les **jetons CSRF « stateless »**. Au moment de l'envoi d'un formulaire qui contient un champ `_csrf_token`, il génère un jeton aléatoire et l'écrit **à la fois dans le champ et dans un cookie** (`samesite=strict`). Le serveur vérifie que les deux correspondent : c'est la technique du *double-submit cookie*.
**Sert à :** protéger la **connexion** et la **déconnexion** (les ids `authenticate` et `logout` dans `config/packages/csrf.yaml`) sans stocker de jeton en session. C'est pour ça qu'il faut envoyer ces formulaires avec `requestSubmit()` et non `submit()`, qui ne déclenche pas l'événement `submit`.

---

## 15. `src/Factory`, `src/Story` et `tests/` : données de test et tests automatiques

### Les factories (Foundry)

> Une **factory** fabrique des entités avec des valeurs par défaut aléatoires mais réalistes (Faker, en français). Par exemple, `UserFactory::createOne(['username' => 'alice'])` crée et enregistre un utilisateur en une ligne. Elles servent aux **tests** et à `AppStory`.

### `src/Factory/UserFactory.php`
**Contient** :
- les valeurs par défaut : un pseudo unique, l'email `{pseudo}@bookswap.test`, le mot de passe déjà haché `PASSWORD_HASH` (c'est le hash de « password »), un compte vérifié et une date de CGU ;
- `admin()` : ajoute `ROLE_ADMIN` ;
- `inactive()` : remplit `inactivatedAt`.

**Sert à :** créer des comptes de test en une ligne.

### `src/Factory/AnnouncementFactory.php`
**Contient** les valeurs par défaut (un vendeur créé automatiquement, un titre, une description, un type aléatoire, un prix seulement pour une vente, le statut `available`) et les variantes `sale($prix)`, `donation()` et `inactive()`.

### `src/Factory/BookFactory.php`
**Contient** un livre aléatoire : une annonce, un titre, un auteur, un ISBN-13, un état aléatoire, et un genre pris dans une liste (Roman, Fantasy, Manga…).

### `src/Factory/BookPageFactory.php`
**Contient** une photo par défaut : une URL `picsum.photos` (une image aléatoire en ligne) et `pageOrder = 1`.

### `src/Factory/ExchangeFactory.php`
**Contient** un échange `pending` entre une annonce et un demandeur.

### `src/Factory/MessageFactory.php`, `CommentFactory.php`, `WishlistFactory.php`
**Contiennent** un message (échange, expéditeur, phrase), un commentaire (annonce, auteur, phrase) et une ligne de wishlist (utilisateur, livre).

### `src/Story/AppStory.php`
**Contient** le **jeu de données de développement** (`#[AsFixture(name: 'main')]`) :
- des listes en dur : 19 pseudos (alice, bob, chloe…), un **catalogue de 36 vrais livres** (titre, auteur, ISBN, genre) et 17 annonces qui regroupent ces livres ;
- `build()` crée les comptes (admin, deux comptes non vérifiés et un compte désactivé, pour tester ces cas), les annonces et leurs livres, des commentaires, des échanges et des wishlists ;
- les échanges passent par **le vrai `ExchangeManager`** (`request`, `sendMessage`, `accept`, `complete`) : les statuts sont donc toujours cohérents avec les vraies règles de l'app.

**Sert à :** `docker compose exec php bin/console foundry:load-fixtures main` remplit la base de dev. Tous les comptes ont le mot de passe `password`. Le chargement est impossible en production : Foundry n'est activé qu'en `dev` et `test` (`config/bundles.php`).

### Les tests (`tests/`)

> Il y a **143 tests**, lancés avec `docker compose exec php bin/phpunit`, sur une base **SQLite** séparée et recréée à chaque fois. Trois types de tests :
> - **unitaires** : une classe testée seule, sans navigateur (voters, validation) ;
> - **de service** : la logique métier avec une vraie base (ExchangeManager) ;
> - **fonctionnels** : un faux navigateur (`KernelBrowser`) qui ouvre des pages, clique, remplit des formulaires et vérifie le HTML.
>
> Les classes `#[DataProvider]` lancent le même test avec plusieurs jeux de données.

### `tests/bootstrap.php`
**Contient** le chargement de l'autoloader et du fichier `.env` (avec `Dotenv::bootEnv`).
**Sert à :** il est lancé avant tous les tests (déclaré dans `phpunit.dist.xml`).

### `tests/Entity/EntityValidationTest.php`
**Teste** les règles `#[Assert]` des entités, sans base de données :
- une vente et un don valides passent ;
- des annonces invalides sont refusées (titre vide ou en espaces, vente sans prix, don avec prix, prix négatif…) ;
- un livre valide passe, et des livres invalides sont refusés (titre vide, ISBN faux…).

### `tests/Security/ExchangeVoterTest.php`
**Teste** `ExchangeVoter` avec un tableau de cas : (rôle de l'utilisateur, statut de l'échange, action), puis le résultat attendu. Par exemple, « le vendeur peut accepter un échange en attente », ou « un inconnu ne peut pas le voir ».

### `tests/Security/AnnouncementVoterTest.php`
**Teste** `AnnouncementVoter` de la même façon : modifier ou retirer selon que l'utilisateur est propriétaire, autre ou admin, et selon le statut de l'annonce.

### `tests/Service/ExchangeManagerTest.php`
**Teste** la logique des échanges :
- une demande crée un échange en attente avec un message par défaut ;
- on ne peut pas faire de demande sur sa propre annonce, ni sur une annonce indisponible ;
- **accepter réserve l'annonce et refuse les autres demandes** ;
- terminer ferme l'échange et l'annonce ;
- annuler un échange accepté rend l'annonce de nouveau disponible ;
- on ne peut pas terminer un échange en attente, ni accepter si l'annonce est déjà réservée ;
- **`testAcceptRereadsAnnouncementChangedByAnotherRequest`** : le verrou relit bien les données à jour ;
- on ne peut pas envoyer de message dans un échange clos.

### `tests/Service/ExchangeNotificationTest.php`
**Teste** les emails :
- une nouvelle demande prévient le vendeur (avec le message) ;
- accepter prévient l'acheteur **et** les autres demandeurs ;
- refuser, terminer et annuler préviennent l'autre participant ;
- seul le premier message d'un « tour de parole » envoie un email ;
- aucun email n'est envoyé à un compte supprimé.

### `tests/Functional/PublicPagesTest.php`
**Teste** :
- les pages publiques répondent (code 200) ;
- la page d'une annonce affiche ses livres, et la recherche trouve une annonce par son titre ;
- une annonce désactivée est cachée aux utilisateurs mais visible par l'admin, et une annonce d'un vendeur désactivé est cachée ;
- les pages privées redirigent un visiteur vers `/login` ;
- `/admin` est interdit (403) à un utilisateur normal.

### `tests/Functional/SecurityTest.php`
**Teste** la connexion (réussie, mauvais mot de passe refusé, compte désactivé refusé) et la déconnexion (sans jeton CSRF elle est **refusée**, avec le formulaire elle marche).

### `tests/Functional/AnnouncementSearchTest.php`
**Teste** 12 recherches avec un `DataProvider` :
- toutes les annonces, les plus récentes d'abord ;
- un mot présent seulement dans un **livre** du pack, puis un mot présent dans l'annonce ;
- dons seulement, par genre, par état ;
- prix max (un don passe toujours), disponibles uniquement ;
- prix croissant (un don compte 0 €), prix décroissant ;
- des filtres combinés ;
- **des valeurs invalides ignorées**, sans erreur.

Il vérifie aussi que les filtres restent remplis dans le formulaire après la recherche.

### `tests/Functional/BookPublicationTest.php`
**Teste** :
- publier un livre seul reprend le titre du livre ;
- **le prototype du formulaire est du HTML valide pour le JavaScript** (le test de régression du bug du bouton « Ajouter un livre ») ;
- publier un pack fonctionne ;
- un pack sans titre et une vente sans prix sont refusés.

### `tests/Functional/BookPhotoTest.php`
**Teste** la publication avec photos (les fichiers sont bien enregistrés), le refus d'un fichier qui n'est pas une image, la suppression d'une photo par le propriétaire, et l'interdiction pour un autre utilisateur.

### `tests/Functional/MyAnnouncementsTest.php`
**Teste** :
- « Mes annonces » ne liste que les miennes ;
- le propriétaire peut modifier le titre et les livres, un autre utilisateur ne peut pas ;
- une annonce réservée ne peut pas être modifiée ;
- **retirer** une annonce refuse les demandes en attente et la cache ;
- un autre utilisateur ne peut pas la retirer.

### `tests/Functional/ExchangeTest.php`
**Teste** le parcours complet dans le navigateur de test :
- demander une annonce ;
- le vendeur ne peut pas demander sa propre annonce ;
- un inconnu ne peut pas ouvrir la conversation ;
- le vendeur voit « Accepter » et « Refuser », l'acheteur seulement « Annuler » ;
- le vendeur accepte puis termine l'échange, l'acheteur ne peut pas accepter sa propre demande ;
- un échange clos cache le formulaire de message ;
- un jeton CSRF invalide est refusé.

### `tests/Functional/WishlistTest.php`
**Teste** :
- le ♥ ajoute puis retire un livre ;
- le cœur est plein si le livre est déjà dans la wishlist ;
- le propriétaire n'a pas de ♥ sur ses propres livres ;
- la wishlist cache les livres des annonces retirées ;
- la wishlist demande d'être connecté.

### `tests/Functional/ProfileTest.php`
**Teste** :
- le profil public n'affiche que les annonces en ligne, et le profil d'un membre inconnu ou désactivé donne une 404 ;
- on peut changer son pseudo et son avatar, et les règles du pseudo sont vérifiées ;
- changer de mot de passe exige l'ancien ;
- **supprimer son compte l'anonymise et nettoie** ses annonces et échanges ;
- avec un mauvais mot de passe, la suppression ne fait rien.

### `tests/Functional/AccountEmailsTest.php`
**Teste** :
- l'inscription envoie un email de confirmation, et le lien **vérifie le compte** ;
- un lien modifié est refusé ;
- un compte non vérifié ne peut pas faire de demande ;
- le bouton « renvoyer le lien » fonctionne ;
- le **mot de passe oublié** fonctionne de bout en bout ;
- il ne révèle pas si une adresse existe, et un compte supprimé ne peut pas réinitialiser son mot de passe ;
- la page de connexion a bien le lien « Mot de passe oublié ».

### `tests/Functional/AdminTest.php`
**Teste** qu'**aucune liste de l'admin n'a de bouton Supprimer** (pour chacun des 8 CRUD), et qu'une annonce ne peut pas être supprimée **même en forgeant la requête à la main**.

---

## 16. `docs/` et documents du projet

### Documents écrits pour ton projet

### `REVISION_ORAL.md`
**Contient** **50 questions et réponses** pour l'oral, en 8 parties (architecture, annonces, recherche, échanges, sécurité, Doctrine, front, tests), plus des questions pièges. Chaque réponse donne les fichiers, le fonctionnement étape par étape et une phrase « À retenir ».
**Sert à :** réviser en se mettant à la place du prof.

### `CHECKLIST.md`
**Contient** la checklist d'amélioration du projet : les corrections prioritaires 🔴, la qualité du code 🟠, les itérations (nouvelles fonctionnalités) 🟢, le design 🎨, les tests 🧪 et l'ordre conseillé. Les éléments faits sont cochés.
**Sert à :** suivre ce qui a été fait et ce qui reste à faire (par exemple : messages non lus, pages légales, PHPStan).

### `docs/journal-mise-en-place.md`
**Contient** ton **journal de mise en place** : où lancer les commandes, base de données et migrations, correction des `UniqueConstraint`, authentification et inscription, comment donner le rôle admin à son compte, le Symfony Profiler…
**Sert à :** garder une trace des étapes et des commandes utilisées au début du projet.

### `DOCUMENTATION_FICHIERS.md`
**Contient** ce document : l'explication de chaque fichier du dépôt.

### `docs/presentation-bookshare.mp4` (non versionné)
**Contient** la vidéo de présentation du projet (8 minutes, voix off). Elle pèse 78 Mo : il vaut mieux ne pas la mettre dans Git.

### Documentation du template « Symfony Docker » (en anglais)

Ces fichiers viennent du template de départ. Ils expliquent l'infrastructure, pas ton application.

| Fichier | Contenu |
|---|---|
| `docs/agents.md` | Utiliser des agents IA de code (OpenCode, Claude Code) dans le conteneur, avec un « bac à sable » réseau optionnel. |
| `docs/alpine.md` | Utiliser une image Alpine Linux (plus légère) au lieu de Debian. |
| `docs/existing-project.md` | Installer ce template Docker sur un projet Symfony existant. |
| `docs/extra-services.md` | Ajouter d'autres services (bases de données, etc.). |
| `docs/makefile.md` | Un `Makefile` d'exemple pour raccourcir les commandes Docker et Symfony. |
| `docs/mysql.md` | Passer de PostgreSQL à **MySQL**. C'est ce qui a été fait dans ton projet. |
| `docs/options.md` | Les options de build : version de Symfony, ports HTTP personnalisés, options du `Caddyfile`. |
| `docs/production.md` | Déployer en production sur un serveur (DigitalOcean…), avec un nom de domaine et HTTPS. |
| `docs/digitalocean-dns.png`, `docs/digitalocean-droplet.png` | Les captures d'écran de `production.md`. |
| `docs/tls.md` | Les certificats HTTPS : faire confiance à l'autorité locale, utiliser ses propres certificats, désactiver HTTPS. |
| `docs/troubleshooting.md` | Les problèmes fréquents : permissions sous Linux, HTTPS, production. |
| `docs/updating.md` | Mettre à jour le template. |
| `docs/xdebug.md` | Déboguer pas à pas avec Xdebug (PhpStorm, VS Code). |

---

## 17. Ce qui n'est pas dans Git (mais existe sur ton disque)

| Dossier ou fichier | Contenu | Pourquoi il n'est pas versionné |
|---|---|---|
| `vendor/` | Toutes les bibliothèques installées par Composer (Symfony, Doctrine, EasyAdmin…) | Il se régénère avec `composer install` à partir de `composer.lock` |
| `var/cache/` | Le cache de Symfony (config compilée, templates Twig compilés en PHP) | Il est régénéré automatiquement. En cas de problème, `bin/console cache:clear` |
| `var/log/` | Les journaux (`dev.log`) : erreurs, requêtes… | Ils sont propres à chaque machine |
| `var/test.db` (selon `.env.test`) | La base SQLite des tests | Elle est recréée à chaque lancement des tests |
| `var/test-uploads/` | Les photos envoyées pendant les tests | Ce sont des fichiers temporaires |
| `public/uploads/books/`, `public/uploads/avatars/` | Les **photos envoyées par les utilisateurs** (créées par `ImageStorage`) | Ce sont des données d'utilisateurs, pas du code |
| `public/bundles/` | Les assets d'EasyAdmin, copiés par `assets:install` | Ils sont générés |
| `assets/vendor/` | Stimulus, téléchargé par `importmap:install` | Il est généré à partir de `importmap.php` |
| `.env.local` | Tes vraies valeurs secrètes (s'il existe) | Les secrets ne vont jamais sur GitHub |
| `.phpunit.cache/`, `.php-cs-fixer.cache` | Les caches des outils | Ils sont générés |

---

## 18. Trois parcours complets, fichier par fichier

### A. « Je cherche “harry” dans la barre de recherche »
1. `templates/home/index.html.twig` ou `announcement/index.html.twig` : le formulaire **GET** envoie vers `/announcements?q=harry`.
2. `public/index.php` → `src/Kernel.php` → le routeur trouve `#[Route('', name: 'announcement_index')]`.
3. `src/Controller/AnnouncementController.php::index()` :
   1. **`src/Model/AnnouncementSearch.php::fromRequest()`** lit et nettoie `q`, `type`, `genre`…
   2. **`src/Repository/AnnouncementRepository.php::searchActive()`** construit la requête : `LIKE '%harry%'` sur l'annonce, `EXISTS` sur les livres, les filtres, le tri, puis la pagination par 12.
   3. `BookRepository::findActiveByAnnouncements()` charge les livres de ces annonces en une requête, et `findGenres()` remplit le filtre.
4. `templates/announcement/index.html.twig` affiche les résultats ; chaque carte vient de `announcement/_card.html.twig` et des macros de `_partials/ui.html.twig`.
5. `assets/styles/app.css` (la mise en page) et `photo_controller.js` (les photos cassées masquées).

### B. « Je publie un pack de 3 livres »
1. `templates/base.html.twig` : le bouton « + Publier » mène à `/books/new`.
2. `src/Controller/BookController.php::new()` : il faut être connecté et avoir confirmé son email. Le formulaire `src/Form/BookPublicationType.php` contient la collection de `BookItemType.php`.
3. `templates/book/new.html.twig` et `_book_entry.html.twig` affichent le formulaire. **`assets/controllers/book_form_controller.js`** ajoute les livres 2 et 3 à partir du prototype, et désactive le prix si c'est un don.
4. L'envoi (POST) suit ce chemin :
   1. `handleRequest()` → `isValid()` : contraintes des champs, `validatePublication()` (titre obligatoire pour un pack, prix pour une vente), photos (`Image`, 5 maximum) et jeton CSRF.
   2. **`src/Service/AnnouncementPublisher.php::publish()`** crée l'`Announcement` et 3 `Book`.
   3. `BookPhotoUploader::attach()` → **`ImageStorage::store()`** enregistre chaque photo dans `public/uploads/books/` sous un nom aléatoire, puis crée une `BookPage`.
   4. Un seul `flush()` enregistre le tout. Les tables touchées sont `announcement`, `book` et `book_page`.
5. Un message flash « Ton pack de 3 livres a bien été publié », puis la redirection vers `/announcements/{id}` (`show.html.twig`).

### C. « Je fais une demande, le vendeur l'accepte »
1. `templates/announcement/show.html.twig` : le formulaire de demande (POST, jeton CSRF `exchange_request_{id}`).
2. `src/Controller/ExchangeController.php::request()` : annonce visible ? jeton CSRF ? email confirmé ? demande déjà existante ? Ensuite :
   1. **`src/Service/ExchangeManager.php::request()`** crée l'`Exchange` (`pending`) et le premier `Message` ;
   2. **`ExchangeNotifier::notify(REQUESTED)`** envoie un email au vendeur (`emails/exchange_notification.html.twig`), visible dans Mailpit.
3. Le vendeur ouvre `/exchanges/{id}` :
   - `ExchangeController::show()` vérifie `#[IsGranted(ExchangeVoter::VIEW)]` ;
   - `templates/exchange/show.html.twig` affiche le chat (`chat_controller.js`) et les boutons filtrés par `is_granted` ;
   - **`src/Security/Voter/ExchangeVoter.php`** n'autorise « Accepter » que pour le vendeur, sur un échange en attente.
4. Il clique sur « Accepter » (POST `/exchanges/{id}/accept`) :
   1. `ExchangeController::transition()` vérifie le voter `ACCEPT` (403 sinon), puis le jeton CSRF ;
   2. **`ExchangeManager::accept()`** passe par `transition()` : transaction + **verrou `PESSIMISTIC_WRITE`** sur l'annonce et l'échange. L'échange passe en `accepted`, l'annonce en `reserved`, le message « ✓ Demande acceptée » est ajouté, **les autres demandes en attente sont refusées**, puis `commit` ;
   3. les emails partent après coup : à l'acheteur (« acceptée »), et aux autres demandeurs (« réservé par quelqu'un d'autre »).
5. Un message flash « Demande acceptée : l'annonce est maintenant réservée. », puis le retour en bas de la conversation (`#bottom`).

> **À retenir pour l'oral :** chaque couche a **un seul rôle**.
> - Le **contrôleur** reçoit la requête et vérifie les droits et le jeton CSRF.
> - Le **voter** décide qui a le droit.
> - Le **formulaire** valide les données.
> - Le **service** applique les règles métier.
> - Le **repository** lit la base, et l'**entité** représente les données.
> - **Twig** affiche le HTML, et **Stimulus** rend la page interactive.
