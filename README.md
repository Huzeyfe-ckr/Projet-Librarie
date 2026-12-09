# BookShare

Site où les membres **donnent ou vendent leurs livres d'occasion**, seuls ou en pack, avec photos et état.
Les autres cherchent par titre, auteur, genre, état ou prix maximal, ajoutent des livres à leur wishlist et
envoient une demande d'échange, suivie dans une conversation jusqu'à la remise du livre.

Projet réalisé dans le cadre de la ressource R5.DWeb-DI.06 (BUT MMI 3).

## Fonctionnalités

- **Annonces** de don ou de vente, pour un livre seul ou un pack (jusqu'à 5 photos par livre)
- **Recherche** paginée : texte libre, genre, état, prix maximal, annonces disponibles, tri
- **Échanges** : demande, conversation, accepter / refuser / terminer / annuler, emails à chaque étape
- **Wishlist**, **avis** sous les annonces, **profil public**
- **Compte** : inscription avec confirmation par email, mot de passe oublié, modification du profil,
  suppression du compte (anonymisation)
- **Administration** EasyAdmin (`/admin`) : modération par désactivation, sans suppression

## Stack

Symfony 8.1 · PHP 8.5 · FrankenPHP (mode worker) · MySQL 8 · Doctrine ORM · Twig · AssetMapper + Stimulus ·
EasyAdmin 5 · PHPUnit + Foundry. Le tout tourne dans Docker (base : le gabarit [Symfony Docker](https://github.com/dunglas/symfony-docker)).

## Installation

Prérequis : Docker Compose v2.10 ou plus.

```bash
docker compose build --pull
docker compose up --wait
```

Au premier démarrage, le conteneur installe les dépendances, applique les migrations et génère un `APP_SECRET`
dans `.env.local` (fichier non versionné).

Remplir la base avec les données de démonstration (disponible seulement en dev et en test) :

```bash
docker compose exec php bin/console foundry:load-fixtures main
```

| Service | Adresse |
|---|---|
| Site | https://localhost (accepter le certificat local) |
| Administration | https://localhost/admin |
| Emails envoyés (Mailpit) | http://localhost:8025 |
| phpMyAdmin | http://localhost:8080 |

### Comptes de démonstration

Créés par `src/Story/AppStory.php`, uniquement en développement. Mot de passe de tous les comptes : `password`.

- `admin@bookswap.test` : administrateur
- `alice@bookswap.test`, `bob@bookswap.test`… : membres

### Configuration

Les valeurs versionnées dans `.env` sont des valeurs **génériques de développement** (`!ChangeMe!`).
Les vraies valeurs se mettent dans `.env.local`, qui n'est pas versionné. En production, `APP_SECRET`
et les identifiants de base sont fournis par l'environnement (`compose.prod.yaml`).

## Tests et qualité

```bash
docker compose exec php bin/phpunit                    # tests (base SQLite jetable)
docker compose exec php vendor/bin/php-cs-fixer check  # style du code
```

La CI GitHub Actions lance aussi les lints Symfony (YAML, Twig, conteneur), les migrations et la validation du schéma.

## Organisation du code

| Dossier | Rôle |
|---|---|
| `src/Controller` | Pages du site et administration (`Admin/`) |
| `src/Entity`, `src/Enum` | Modèle de données et statuts |
| `src/Repository` | Requêtes (recherche, listes filtrées) |
| `src/Service` | Logique métier : `AnnouncementPublisher`, `ExchangeManager`, `AccountManager`… |
| `src/Security/Voter` | Droits sur les annonces et les échanges |
| `src/Form` | Formulaires et leurs contraintes |
| `templates`, `assets` | Vues Twig, CSS et contrôleurs Stimulus |
| `tests` | Tests unitaires, de service et fonctionnels |

Documentation détaillée : [DOCUMENTATION_FICHIERS.md](DOCUMENTATION_FICHIERS.md) (rôle de chaque fichier) et
[docs/journal-mise-en-place.md](docs/journal-mise-en-place.md) (journal du début du projet).
Les autres fichiers de `docs/` viennent du gabarit Symfony Docker (déploiement, TLS, Xdebug…).
