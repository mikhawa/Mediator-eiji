# Intégration continue et déploiement (GitHub Actions)

> Étape 13 de `PLAN.md`, rédigé par `redacteur-docs` (2026-12-10), mis à jour le 2026-12-26 d'après l'arbre de travail (non committé) : workflow `deploy-preprod.yaml` ajouté, déploiement sur Dokploy.
> Sources : `.github/workflows/ci.yaml` et `.github/workflows/deploy-preprod.yaml`. Vue d'ensemble : [overview.md](../architecture/overview.md). Préproduction : [vps-preprod.md](vps-preprod.md). Images : [docker-setup.md](docker-setup.md).

Deux workflows :

| Workflow | Fichier | Déclencheur | Rôle |
| --- | --- | --- | --- |
| `CI` | `ci.yaml` | chaque push et pull request ; appelé par `deploy-preprod` | installation, audit, lints, migrations sur base jetable, PHPUnit, construction des images |
| `Déploiement préprod` | `deploy-preprod.yaml` | **manuel uniquement** (« Run workflow »), branche `main` du fork | CI, publication des images sur GHCR, analyse, déploiement sur Dokploy |

**Statut :** le premier passage réel de `ci.yaml` est vert depuis le 2026-12-10 (commit `a575450`, run 48531452629 : jobs `tests` et `image-preprod`). Le workflow `deploy-preprod.yaml` **n'a pas encore été exécuté** sur GitHub.

---

## 1. Déclencheurs

**`ci.yaml`**

```yaml
on:
  push:            # toutes les branches
  pull_request:    # toutes les pull requests
  workflow_call:   # appelé par deploy-preprod.yaml
```

**`deploy-preprod.yaml`**

```yaml
on:
  workflow_dispatch:
    inputs:
      image_sha:   # facultatif : SHA complet d'un commit de main déjà publié (retour à une version)
```

Aucun push ne déclenche le déploiement. Hors du dépôt `mikhawa/Mediator-eiji`, tous les jobs sont ignorés ; hors de `main`, le job `guard` échoue.

## 2. Droits et concurrence

- `ci.yaml` : `permissions: contents: read` au niveau du workflow. Aucun job n'écrit de statut ni de paquet.
- `deploy-preprod.yaml` : `contents: read` au niveau du workflow ; `packages: write` **uniquement** au job `publish`, `packages: read` aux jobs `images`, `scan` et `deploy`.
- `persist-credentials: false` sur tous les `actions/checkout` : le jeton Git n'est pas laissé dans `.git/config`.
- Concurrence de `ci.yaml` : un groupe par workflow et par référence. Sur une branche autre que `main`, une nouvelle exécution annule la précédente ; sur `main`, aucune annulation.
- Concurrence de `deploy-preprod.yaml` : groupe `deploy-preprod`, **sans annulation** (on n'interrompt jamais un déploiement en cours).

## 3. Secrets

**La CI n'a besoin d'aucun secret.** Le mot de passe root MariaDB du job (`ci_root_password`) n'est pas un secret : le service disparaît avec le job. Dépendances sans secret :

| Réglage | Fichier | Effet en test |
| --- | --- | --- |
| `MAILER_DSN` | `config/packages/mailer.yaml` (`when@test`) | `null://null` : aucun email réel |
| transport `async` et `failed` | `config/packages/messenger.yaml` (`when@test`) | `in-memory://` : pas de table, pas de worker |
| `not_compromised_password` | `config/packages/validator.yaml` (`when@test`) | désactivé : pas d'appel réseau |
| `schema_filter` | `config/packages/doctrine.yaml` (`when@test`) | exclut `messenger_messages` de la validation du schéma |

**Le déploiement** lit quatre secrets, stockés dans l'**environnement** GitHub `preprod` (et non au niveau du dépôt) : `DOKPLOY_URL`, `DOKPLOY_API_KEY`, `DOKPLOY_COMPOSE_ID`, `PREPROD_URL`. Le job `deploy` est le seul à déclarer `environment: preprod`. Procédure complète : [vps-preprod.md](vps-preprod.md) (§ 2).

Les secrets de l'application (`APP_SECRET`, mots de passe…) ne passent jamais par GitHub : ils sont saisis dans Dokploy.

## 4. Job `tests` de `ci.yaml` : lints, migrations, PHPUnit

Runner `ubuntu-24.04`, délai de 20 minutes. Variables du job : `APP_ENV=test`, `TAILWIND_VERSION=v3.4.19`, `DATABASE_URL=mysql://root:ci_root_password@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`.

### Service MariaDB

Service `database` : `mariadb:11.4.14` (même version que `compose.yaml`), port `3306` publié sur le runner, healthcheck `healthcheck.sh --connect --innodb_initialized` (intervalle 5 s, 20 tentatives). Les étapes suivantes ne démarrent qu'à la base saine.

### Base de test

Doctrine ajoute `_test` au nom de la base en environnement de test (`dbname_suffix`, `config/packages/doctrine.yaml`) : la `DATABASE_URL` pointe sur `app`, les commandes travaillent sur `app_test`. Le compte `root` crée la base.

### Étapes

| Étape | Commande | Pourquoi |
| --- | --- | --- |
| Récupérer le code | `actions/checkout` | source |
| Installer PHP 8.5 | `shivammathur/setup-php`, `php-version: '8.5'`, extensions `intl pdo_mysql gd zip apcu mbstring ctype iconv`, `tools: composer:2.11.3`, `memory_limit=512M` | même version mineure et mêmes extensions que `docker/php/Dockerfile` ; plus rapide qu'une construction d'image |
| Cache Composer | `actions/cache`, clé `composer-<OS>-<hash de composer.lock>` | évite de retélécharger les paquets |
| Valider `composer.json` | `composer validate --strict` | `composer.lock` désynchronisé |
| Installer les dépendances | `composer install --prefer-dist --no-progress --no-interaction` | les scripts Composer téléchargent aussi les paquets JavaScript d'AssetMapper (accès réseau) |
| Cache du binaire Tailwind | `actions/cache`, chemin `var/tailwind/<version>` | évite de retélécharger le binaire (environ 40 Mo) |
| Installer et vérifier Tailwind | `docker/tailwind/install.sh "$TAILWIND_VERSION"` | **vérifie la SHA-256** (empreinte épinglée dans `docker/tailwind/`) avant toute exécution |
| Compiler le CSS | `php bin/console tailwind:build` | sans CSS compilé, le rendu des pages échoue |
| Audit | `composer audit` | vulnérabilités connues des dépendances ; un nouvel avis peut faire échouer le job sans changement de code |
| Lint conteneur | `php bin/console lint:container` | services et injections cohérents |
| Lint Twig | `php bin/console lint:twig templates/` | syntaxe des gabarits |
| Lint YAML | `php bin/console lint:yaml config/ --parse-tags` | syntaxe de la configuration |
| Lint des traductions | `php bin/console lint:translations` | fichiers de catalogue fr, en, es |
| Créer la base de test | `php bin/console doctrine:database:create --if-not-exists` | crée `app_test` |
| Migrations | `php bin/console doctrine:migrations:migrate -n` | le schéma se construit uniquement par migrations |
| Valider le schéma | `php bin/console doctrine:schema:validate` | mapping Doctrine = base migrée |
| PHPUnit | `php bin/phpunit` | tests (panier, commande, paiement, stock…) |

Chaque étape échoue le job au premier code de retour non nul. L'ordre compte : migrations, puis validation du schéma, puis PHPUnit.

Les étapes Tailwind et `lint:translations` ont été ajoutées après le premier passage vert : **leur passage sur GitHub reste à confirmer** dans l'onglet Actions.

## 5. Job `image-preprod` de `ci.yaml` : construction sans publication

Runner `ubuntu-24.04`, délai de 20 minutes, en parallèle du job `tests`.

```bash
docker build --target php   --file docker/Dockerfile.prod --tag mediator-php:ci .
docker build --target nginx --file docker/Dockerfile.prod --tag mediator-nginx:ci .
```

Ce job ne publie rien. Il vérifie que `docker/Dockerfile.prod` se construit sans les dépendances de dev : `composer install --no-dev`, `docker/tailwind/install.sh`, `importmap:install`, `tailwind:build --minify`, `asset-map:compile` et `cache:warmup`. Le binaire Tailwind est supprimé de l'image. Pour la construction locale, voir [vps-preprod.md](vps-preprod.md) (§ 10).

## 6. Actions épinglées par SHA

Toutes les actions sont référencées par leur SHA de commit complet, version en commentaire dans le fichier :

| Action | Version | SHA | Fichier |
| --- | --- | --- | --- |
| `actions/checkout` | v7.0.1 | `3d3c42e5aac5ba805825da76410c181273ba90b1` | `ci.yaml`, `deploy-preprod.yaml` |
| `shivammathur/setup-php` | 2.40.0 | `eb7c497e18156a6bbabfef1d3a82760b9eda3962` | `ci.yaml` |
| `actions/cache` | v6.1.0 | `55cc8345863c7cc4c66a329aec7e433d2d1c52a9` | `ci.yaml` |
| `docker/setup-buildx-action` | v4.4.1 | `f87e5991a6d7451dcb8d9637bfbc97413f497069` | `deploy-preprod.yaml` |
| `docker/login-action` | v4.8.0 | `8aa5831fb8d48d8f76594c7ddde61ae58019f550` | `deploy-preprod.yaml` |
| `docker/build-push-action` | v7.4.0 | `c3c9e263c25d99ce0380d002d59b67737d91b0dc` | `deploy-preprod.yaml` |

Image d'analyse `anchore/grype:v0.124.0`, épinglée par **digest** (`sha256:4a04a5aa…`) dans `deploy-preprod.yaml` ; version choisie pour l'avis GHSA-6gxw-85q2-q646 (versions de Grype antérieures à 0.104.1 concernées).

Les SHA sont relevés via l'API GitHub (le fichier l'indique pour chaque action). Pour mettre à jour une action :

```bash
gh api repos/actions/checkout/commits/v7.0.1 --jq .sha
```

Remplacer le SHA et le commentaire de version dans le même commit.

## 7. Composer 2.11.3

Version figée à trois endroits, à changer ensemble : `tools: composer:2.11.3` dans `ci.yaml`, `COPY --from=composer:2.11.3` dans `docker/php/Dockerfile` et `docker/Dockerfile.prod`.

## 8. Workflow `deploy-preprod.yaml`

Déclenchement manuel (« Run workflow », branche `main`). **Lancer le workflow vaut accord de publication des images sur GHCR** ; le déploiement a sa propre approbation (environnement `preprod`, § 8.2).

### 8.1 Jobs

| Job | Rôle |
| --- | --- |
| `guard` | refuse une autre branche que `main`, un `image_sha` mal formé (40 caractères hexadécimaux), et une exécution périmée (`main` a avancé depuis le lancement) |
| `tests` | appelle `ci.yaml` (`workflow_call`) ; ignoré pour un retour à une version (`image_sha` renseigné) |
| `publish` | construit et pousse `…-php:<sha>` et `…-nginx:<sha>` sur GHCR (`docker/Dockerfile.prod`, cibles `php` et `nginx`), avec provenance et SBOM. **Aucun cache partagé** : un cache altéré ne doit pas entrer dans les images. |
| `images` | résout les **digests** des deux images (publiées, ou du `image_sha` demandé, qui doit être un ancêtre de `main`) |
| `scan` | Grype sur les deux images (amd64, `--only-fixed --fail-on critical`) : une CRITICAL **avec correctif** bloque ; avertissement seulement pour un retour à une version |
| `deploy` | environnement `preprod` (approbation manuelle) ; vérifie les quatre secrets ; revérifie que `main` n'a pas avancé ; repère le dernier déploiement réussi dans Dokploy ; prépare les fichiers compose (version courante et précédente, images par digest) ; valide la syntaxe avec des valeurs factices ; envoie à Dokploy (`compose.update`, `compose.deploy`) ; attend le résultat (15 minutes) ; vérifie que `PREPROD_URL` répond **200** (toute autre réponse pendant 3 minutes déclenche le retour arrière) ; retour arrière automatique en cas d'échec |

Le fichier compose déployé est `compose.preprod.yaml` du commit de `main`, dont les lignes `image:` sont remplacées par les digests. Les secrets de l'application ne transitent pas par ce workflow.

### 8.2 Approbation

Le job `deploy` s'arrête à l'environnement `preprod` jusqu'à l'approbation du *required reviewer*. Procédure de configuration : [vps-preprod.md](vps-preprod.md) (§ 2.1). Relancer les jobs en échec (« Re-run failed jobs ») ne rejoue pas `guard` ; le job `deploy` revérifie néanmoins que `main` n'a pas avancé, et l'approbation est demandée à nouveau.

### 8.3 Limites

- Le workflow n'a **jamais été exécuté** sur GitHub à ce jour : aucune de ses étapes Dokploy n'est vérifiée en conditions réelles.
- Les endpoints de l'API Dokploy utilisés (`compose.update`, `compose.deploy`, `deployment.allByCompose`) et le format du titre des déploiements (`release <sha>`, `rollback <sha>`) n'ont pas été vérifiés sur une instance Dokploy réelle.
- Seule l'architecture linux/amd64 est publiée.

## 9. Reproduire la CI en local

Le conteneur `php` de dev joue le rôle du runner. Les commandes de test passent en environnement `test` (`-e APP_ENV=test`) pour utiliser `app_test` :

```bash
docker compose up -d --build
docker compose exec php composer validate --strict
docker compose exec php composer audit
docker compose exec php sh docker/tailwind/install.sh v3.4.19 .
docker compose exec php php bin/console tailwind:build
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/ --parse-tags
docker compose exec php php bin/console lint:translations
docker compose exec -e APP_ENV=test php php bin/console doctrine:database:create --if-not-exists
docker compose exec -e APP_ENV=test php php bin/console doctrine:migrations:migrate -n
docker compose exec -e APP_ENV=test php php bin/console doctrine:schema:validate
docker compose exec php php bin/phpunit
```

Construction des images de préproduction (même commande que le job `image-preprod`) :

```bash
docker build --target php   --file docker/Dockerfile.prod --tag mediator-php:ci .
docker build --target nginx --file docker/Dockerfile.prod --tag mediator-nginx:ci .
```

Écarts avec le runner : la base de dev a les droits de l'utilisateur `app` (le script `docker/mariadb/` crée `app_test`) ; la version de PHP vient de l'image `php:8.5.x-fpm`, le job installe PHP 8.5 avec `setup-php`.

## 10. Historique et pistes

- **2026-12-10** : premier passage réel vert de `ci.yaml` (`a575450`) : SHA des actions valides, `setup-php` avec PHP 8.5, base saine dans le délai, `composer install` et `composer audit` passent, `image-preprod` se construit, durée sous 20 minutes.
- **2026-12-26** : ajout de `deploy-preprod.yaml` (publication GHCR, analyse Grype, déploiement Dokploy), étapes Tailwind et `lint:translations` dans `ci.yaml`. Non encore exécutés sur GitHub.

Pistes non mises en place : Dependabot pour les actions (`.github/dependabot.yml` absent), environnement `production`, copie des sauvegardes hors du serveur (voir [vps-preprod.md](vps-preprod.md), § 6).
