# Préproduction sur serveur Dokploy

> Rédigé le 2026-12-26 d'après les fichiers du dépôt. Sources : `.github/workflows/deploy-preprod.yaml`, `compose.preprod.yaml`, `compose.preprod.build.yaml`, `.env.preprod.dist`, `docker/Dockerfile.prod`, `docker/nginx/preprod.conf`.
> **Non testé sur un vrai Dokploy à ce jour.** Ce qui a été vérifié localement est indiqué comme tel.

**Mise en ligne : uniquement avec l'accord explicite de l'utilisateur.** Le paiement factice (`FAKE_PAYMENT_ENABLED=1`, fixé par `compose.preprod.yaml`) est réservé à la préproduction : ne jamais le reprendre en production.

Architecture : Traefik (géré par Dokploy) termine le HTTPS et transmet à `nginx` (port 80) par le réseau `dokploy-network`. `nginx` impose une authentification basique et transmet à `php` (PHP-FPM). Le workflow GitHub « Déploiement préprod » publie les images sur GHCR puis demande à Dokploy de déployer le fichier `compose.preprod.yaml`. Il n'y a ni VPS géré à la main, ni `git pull`, ni script `deploy.sh`.

---

## 1. Marche à suivre du premier déploiement

L'ordre compte : l'environnement GitHub `preprod` doit exister avant ses secrets, et le service Dokploy avant `DOKPLOY_COMPOSE_ID`.

1. **Fusionner** la branche dans `main` du fork `mikhawa/Mediator-eiji` (le workflow ne tourne que là).
2. **GitHub, environnement** : Settings > Environments > New environment `preprod` (détails au § 2).
3. **Dokploy, service** : créer un projet et un service « Docker Compose » en source **Raw** avec les réglages du § 3. Noter son identifiant (`DOKPLOY_COMPOSE_ID`).
4. **Dokploy, variables** : onglet Environment du service, saisir les variables obligatoires (§ 3.3), enregistrer.
5. **GitHub, secrets** : dans l'environnement `preprod`, créer `DOKPLOY_URL`, `DOKPLOY_API_KEY`, `DOKPLOY_COMPOSE_ID`, `PREPROD_URL` (§ 2.2).
6. **Domaine HTTPS** : Dokploy, service `nginx`, port 80, HTTPS activé (§ 3.1), DNS déjà pointé vers le serveur. **Avant** le lancement : le contrôle final du workflow interroge `PREPROD_URL`. Si Dokploy ne propose pas `nginx`, coller d'abord `compose.preprod.yaml` dans la source Raw et enregistrer, sans déployer.
7. **Lancer** : Actions > « Déploiement préprod » > Run workflow, branche `main`. Ce clic vaut accord de publication des images sur GHCR. Le déploiement attend ensuite l'approbation de l'environnement `preprod` (§ 4).
8. **Paquets GHCR** : à la première publication, les paquets `…-php` et `…-nginx` sont privés et Dokploy ne peut pas les télécharger. **Pendant l'attente de l'approbation**, les rendre publics ou enregistrer GHCR dans Dokploy (§ 5).
9. **Approuver** le déploiement.
10. **Vérifier** (§ 4.3) : sans mot de passe, 401 ; avec le mot de passe, le catalogue s'affiche (vide : aucune donnée de démo).
11. **Premier administrateur** (§ 9), puis tester le formulaire de contact et les emails (§ 8).
12. **Checklist** avant toute ouverture (§ 13).

---

## 2. GitHub

### 2.1 Environnement `preprod`

Settings > Environments > New environment `preprod` :

- **Required reviewers** : le propriétaire du dépôt. Le déploiement attend cette approbation manuelle.
- **Prevent self-review** : **décoché**, sinon le propriétaire ne peut pas approuver son propre lancement.
- **Deployment branches** : « Selected branches », seulement `main`.

Le job `deploy` est le seul à déclarer `environment: preprod` : les secrets ci-dessous ne sont donc pas visibles des autres jobs, ni des autres workflows.

### 2.2 Secrets de l'environnement

Tous en **secret** (les journaux d'un dépôt public sont lisibles par tous) :

| Secret | Contenu |
| --- | --- |
| `DOKPLOY_URL` | adresse de Dokploy, `https://hote[:port]`, sans chemin ni « / » final |
| `DOKPLOY_API_KEY` | clé d'API Dokploy d'un compte limité au projet (Settings > Profile > API keys) |
| `DOKPLOY_COMPOSE_ID` | identifiant du service Compose (§ 1, étape 3) |
| `PREPROD_URL` | adresse publique du site, `https://…` (vérifiée après le déploiement) |

Les secrets **de l'application** (`APP_SECRET`, mots de passe, `BASIC_AUTH`…) ne vont **pas** dans GitHub : ils restent dans l'onglet Environment de Dokploy. Le workflow ne les lit ni ne les modifie.

### 2.3 Lancer le workflow

Actions > « Déploiement préprod » > Run workflow. Une seule entrée facultative :

- `image_sha` **vide** : déploie le dernier commit de `main`. Si `main` a avancé depuis le lancement, le workflow refuse.
- `image_sha` = SHA complet (40 caractères) d'un commit de `main` **déjà publié** : retour à cette version (§ 7.1).

Le workflow n'est déclenché par aucun push. Le dépôt amont (hors `mikhawa/Mediator-eiji`) ignore tous ses jobs.

---

## 3. Dokploy

### 3.1 Réglages du service

| Réglage | Valeur |
| --- | --- |
| Type | Docker Compose |
| Source | **Raw** (contenu collé ou envoyé par le workflow) |
| Type de fichier | docker-compose |
| Fichier | `compose.preprod.yaml` **uniquement**. Jamais `compose.preprod.build.yaml` (il construit les images sur place : `target php: failed to solve`, § 11). |
| Autodeploy | **désactivé** (seul le workflow déploie) |
| Create env file | **activé** (les variables de l'onglet Environment deviennent le fichier `.env` du projet) |
| Isolated Deployment | **désactivé** |
| Randomize | **désactivé** (noms de conteneurs et de volumes stables) |
| Domaine | HTTPS, service `nginx`, **port 80**. Le domaine réel n'est jamais écrit dans le dépôt. |

Le workflow remplace les lignes `image:` par les digests GHCR avant chaque envoi : le contenu du fichier dans Dokploy n'a pas besoin d'être retouché.

**Pas d'authentification basique dans Traefik** : elle est imposée par `nginx` (`BASIC_AUTH`), pour qu'aucun réglage oublié dans Dokploy n'ouvre le site.

**Ne jamais utiliser « Fresh volumes »** : cela réinitialise les volumes (base de données, images produits, sessions).

### 3.2 Compte et clé d'API

La clé d'API doit appartenir à un compte limité au projet de la préproduction. Elle sert au workflow (`compose.update`, `compose.deploy`, lecture de l'historique des déploiements). Les endpoints de l'API Dokploy utilisés par le workflow n'ont pas été vérifiés sur une instance réelle.

### 3.3 Variables d'environnement (onglet Environment)

Générer chaque secret avec `openssl rand -hex 32` (hexadécimal : sans risque dans l'URL de la base).

**Obligatoires** (sans elles, Compose refuse de démarrer, avec le message « required variable … is missing ») :

| Variable | Rôle |
| --- | --- |
| `APP_SECRET` | secret Symfony |
| `DB_PASSWORD` | mot de passe de l'utilisateur applicatif MariaDB |
| `DB_ROOT_PASSWORD` | mot de passe root MariaDB (sauvegardes) |
| `DEFAULT_URI` | `https://preprod.exemple.org`, sans « / » final (liens des emails) |
| `TRUSTED_HOSTS` | expression régulière des noms d'hôte, points échappés : `^preprod\.exemple\.org$` |
| `TRUSTED_PROXIES` | sous-réseau de `dokploy-network` (voir ci-dessous). Jamais `REMOTE_ADDR`. Valeur fausse : le site ne reconnaît ni HTTPS ni l'IP du client. |
| `BASIC_AUTH` | `utilisateur:{SSHA}…` (voir ci-dessous) |
| `MAILER_DSN` | `smtp://mailer:1025` (Mailpit, défaut) ou un SMTP réel (§ 8) |
| `CONTACT_RECIPIENT` | adresse qui reçoit les messages du formulaire de contact |

**Facultatives** (défauts entre parenthèses) :

| Variable | Rôle |
| --- | --- |
| `COMPOSE_PROFILES` | `mailpit` (défaut de `.env.preprod.dist`) active Mailpit. Vider pour un SMTP réel. *À confirmer : Dokploy doit passer cette variable à Compose.* |
| `DB_NAME` (`app`), `DB_USER` (`app`) | base et utilisateur applicatif |
| `BACKUP_DIR` (`/var/backups/mediator-preprod`) | dossier des sauvegardes, **sur le serveur**, chemin absolu |
| `BACKUP_KEEP` (`7`), `BACKUP_MAX_MB` (`2048`) | rotation et plafond des sauvegardes (§ 6) |
| `PHP_MEM_LIMIT` (`2g`), `PHP_CPUS` (`1.0`), `DB_MEM_LIMIT` (`1g`), `DB_CPUS` (`1.0`), `WORKER_MEM_LIMIT` (`384m`), `WORKER_CPUS` (`1.0`), `NGINX_MEM_LIMIT` (`128m`), `NGINX_CPUS` (`1.0`), `MIGRATE_MEM_LIMIT` (`512m`), `MIGRATE_CPUS` (`1.0`), `MAILPIT_MEM_LIMIT` (`256m`) | plafonds par conteneur. Les `*_CPUS` ne doivent pas dépasser les cœurs du serveur. |
| `MAILPIT_UI_PORT` (`8025`) | port de l'interface Mailpit, sur la boucle locale du serveur |

À ne **pas** renseigner : `PHP_IMAGE` et `NGINX_IMAGE` (le workflow les écrit dans le fichier), `FAKE_PAYMENT_ENABLED` (fixé à 1 par `compose.preprod.yaml`), `HTTP_PORT` et `IMAGE_TAG` (essai local seulement).

**`TRUSTED_PROXIES`** : PHP voit comme pair le conteneur `nginx`, qui transmet l'adresse de Traefik. Il faut donc le sous-réseau de `dokploy-network`, lu sur le serveur :

```bash
docker network inspect dokploy-network --format '{{range .IPAM.Config}}{{.Subnet}},{{end}}' | sed 's/,$//'
```

Le résultat (un seul sous-réseau attendu, par exemple `10.0.1.0/24`) va tel quel dans `TRUSTED_PROXIES`.

**`BASIC_AUTH`** : générer la ligne avec la commande de `.env.preprod.dist` (le mot de passe n'apparaît pas dans l'historique de la commande) :

```bash
read -rsp 'Mot de passe : ' P; echo; S=$(openssl rand -hex 8); echo "testeur:{SSHA}$( { printf '%s' "$P$S" | openssl sha1 -binary; printf '%s' "$S"; } | base64 )"; unset P S
```

Remplacer `testeur` par l'identifiant voulu. Le format `{SSHA}` (sans `$`, que Compose interpréterait) : vérifié localement avec l'image `nginx:alpine` (nginx 1.29.8), mot de passe bon accepté et mauvais refusé. La version de production (1.30.9) n'a pas été testée. Le conteneur `nginx` refuse de démarrer si le format n'est pas `utilisateur:{SSHA}…`.

---

## 4. Déploiement

Enchaînement du workflow `deploy-preprod.yaml` :

1. **Contrôles** : branche `main` du fork, `image_sha` bien formé, et `main` n'a pas avancé depuis le lancement.
2. **CI complète** (même workflow que chaque push, `ci.yaml`) : installation, audit Composer, lints, migrations sur base jetable, PHPUnit, construction des images.
3. **Publication** sur GHCR des images `…-php:<sha>` et `…-nginx:<sha>` (provenance et SBOM, sans cache partagé).
4. **Résolution par digest** des deux images.
5. **Analyse Grype** : une vulnérabilité CRITICAL **avec correctif** bloque le déploiement (avertissement seulement en cas de retour à une version).
6. **Approbation** de l'environnement `preprod` (§ 2.1).
7. **Envoi** du fichier compose à Dokploy (`compose.update`), puis déploiement (`compose.deploy`).
8. **Attente** du résultat (15 minutes au plus). « done » signifie : `docker compose up` a réussi, c'est-à-dire sauvegarde et migrations terminées, PHP en bonne santé (la page du catalogue interroge la base) et nginx démarré.
9. **Contrôle public** : `PREPROD_URL` doit répondre **401**. Un **200 déclenche le retour arrière** et le message « LE SITE EST OUVERT SANS MOT DE PASSE ».

Un déploiement recrée en pratique les conteneurs `php` et `nginx` (nouvelles images) : **le site peut être coupé pendant le déploiement** (aucune mise à jour sans interruption).

### 4.1 Ordre de démarrage de la stack

`database` (sain) → `backup` (sauvegarde) → `migrate` (migrations) → `php` et `worker` → `nginx`. Un échec de sauvegarde bloque les migrations, donc le déploiement.

### 4.2 Retour à une version

Relancer le workflow avec `image_sha` = SHA complet d'un commit de `main` **déjà publié** (les images doivent exister dans GHCR). Ce chemin saute la CI, ne republie rien, et l'analyse Grype n'est qu'un avertissement.

### 4.3 Vérification du contrôle public

```bash
curl -sI https://preprod.exemple.org/            # attendu : 401 et en-têtes de sécurité
curl -s  https://preprod.exemple.org/healthz     # attendu : ok (sans mot de passe, comme /robots.txt)
curl -s -u 'utilisateur:mot-de-passe' -o /dev/null -w '%{http_code}\n' https://preprod.exemple.org/instruments   # attendu : 200
```

Vérifier aussi que l'IP vue par Symfony est celle du navigateur et non celle de Traefik : une erreur `Jeton CSRF invalide` au formulaire de connexion indique presque toujours un `TRUSTED_PROXIES` faux (§ 11).

### 4.4 Retour arrière automatique

Déclenché si le déploiement échoue, si le contrôle public échoue, ou si le site répond 200. La cible est le **dernier déploiement réussi dans Dokploy** (pas le dernier envoyé). Le fichier compose de cette version est renvoyé et redéployé.

- **Premier déploiement** : aucune cible connue, donc pas de retour automatique. Corriger et relancer.
- **Base de données : jamais restaurée automatiquement.** Si `migrations/` diffère entre les deux versions, le workflow l'annonce : vérifier le journal du service `migrate` et la sauvegarde (§ 6).
- Une version antérieure peut ne pas être compatible avec le schéma migré : le retour arrière ne défait pas les migrations.

---

## 5. Paquets GHCR

Les images portent les noms `ghcr.io/<proprietaire>/<depot>-php` et `ghcr.io/<proprietaire>/<depot>-nginx` (en minuscules), avec les tags `<sha>`.

Au premier push, les paquets sont **privés**. Deux options :

- **Les rendre publics** : Packages > paquet > Package settings > Change visibility. Les images ne contiennent aucun secret ; le dépôt étant public, le code applicatif y est déjà lisible.
- **Enregistrer GHCR dans Dokploy** avec un jeton GitHub (classique) ayant la permission `read:packages`. Le jeton reste dans Dokploy, pas dans le dépôt.

Dokploy tire les images sur le serveur : c'est lui qui a besoin de l'accès, pas le workflow (qui a déjà son propre `GITHUB_TOKEN`).

Seule l'architecture **linux/amd64** est publiée. Un serveur ARM affiche `exec format error` ou `no matching manifest`.

---

## 6. Sauvegardes

### 6.1 Ce qui est fait

Le service `backup` s'exécute à chaque `up`, avant `migrate` :

- `mariadb-dump --single-transaction --routines --triggers` de la base, compressé en `gzip`, dans `BACKUP_DIR` **sur le serveur** (un dossier, pas un volume Docker : `down --volumes` ne le supprime pas) ;
- nom : `db-AAAAMMJJ-HHMMSS.sql.gz` ; vérifié par la ligne « Dump completed » en fin de fichier avant d'être renommé ;
- **rotation** : une sauvegarde de moins de 30 jours n'est jamais supprimée ; au-delà, seules les `BACKUP_KEEP` plus récentes sont gardées ;
- **plafond** : si le dossier atteint `BACKUP_MAX_MB`, la sauvegarde est refusée et **le déploiement s'arrête** (libérer de la place à la main).

Les sauvegardes sont sur le **même serveur** que la base : elles ne protègent pas contre la perte du serveur.

### 6.2 Ce qui n'est pas fait

- **Copie hors serveur** : non automatisée. À mettre en place à la main (par exemple `rsync` ou `scp` vers une autre machine), à décider.
- **Images produits** (volume `uploads`) : aucune sauvegarde par le dépôt. À sauvegarder à la main avec la base.
- **Miniatures** (volume `media`) : régénérables, pas de sauvegarde.

### 6.3 Restauration : NON TESTÉE

La procédure ci-dessous n'a **jamais été exécutée**. La tester sur une copie avant d'en avoir besoin.

```bash
# Lister les sauvegardes, sur le serveur
ls -lh /var/backups/mediator-preprod/
# Identifier le conteneur de base (le nom dépend du projet Dokploy)
docker ps --format '{{.Names}}' | grep database
# Restaurer (écrase les tables présentes : --add-drop-table est le défaut de mariadb-dump)
gunzip -c /var/backups/mediator-preprod/db-AAAAMMJJ-HHMMSS.sql.gz \
  | docker exec -i <conteneur-database> sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
```

---

## 7. Retour à une version et incidents de déploiement

Les incidents courants sont listés au § 11. En cas d'échec sans retour arrière possible (premier déploiement, retour arrière lui-même en échec) : intervenir dans Dokploy (onglet Deployments, journal du service concerné) puis relancer le workflow avec `image_sha`.

---

## 8. Emails, formulaire de contact et Mailpit

| Option | `MAILER_DSN` | `COMPOSE_PROFILES` | Effet |
| --- | --- | --- | --- |
| Mailpit (défaut) | `smtp://mailer:1025` | `mailpit` | aucun email ne quitte le serveur ; consultation par tunnel SSH |
| SMTP réel | `smtp://utilisateur:motdepasse@serveur-smtp:587` | vide | de vrais destinataires peuvent recevoir des emails de test : en connaissance de cause |

Le worker envoie les emails de confirmation de commande et les messages du formulaire de contact (destinataire `CONTACT_RECIPIENT`, adresse du visiteur en `Reply-To`). Le formulaire ne renvoie aucun accusé au visiteur et n'enregistre rien en base. Les échecs sont réessayés trois fois (1 s, 3 s, 9 s) puis placés en « failed ».

Interface Mailpit (profil `mailpit` actif, port publié sur la boucle locale du serveur) :

```bash
ssh -L 8025:127.0.0.1:8025 utilisateur@<hote-preprod>
# puis ouvrir http://localhost:8025 sur le poste
```

Consulter les échecs d'envoi (conteneur `php`, nom à lire avec `docker ps`) :

```bash
docker exec -it <conteneur-php> php bin/console messenger:failed:show
```

---

## 9. Premier administrateur

Le back-office `/admin` est réservé à `ROLE_ADMIN`. La préproduction n'a pas de données de démo : le premier administrateur se crée à la main. **Non testé sur le serveur.**

1. Générer le hash du mot de passe (la commande demande le mot de passe) :

   ```bash
   docker exec -it <conteneur-php> php bin/console security:hash-password
   ```

2. Insérer le compte. La table `user` a les colonnes `id BINARY(16)`, `email` (unique), `roles JSON`, `password`, `first_name`, `last_name` et `created_at`, toutes obligatoires :

   ```bash
   docker exec -i <conteneur-database> sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' <<'SQL'
   INSERT INTO `user` (id, email, roles, password, first_name, last_name, created_at)
   VALUES (UNHEX(REPLACE(UUID(),'-','')), 'admin@exemple.org', '["ROLE_ADMIN"]', '<hash>', 'Admin', 'Preprod', NOW());
   SQL
   ```

   Remplacer `<hash>` par la sortie de l'étape 1 (il contient des `$`, d'où le guillemet simple). `UUID()` produit un UUID de version 1, pas un UUIDv7 : sans conséquence fonctionnelle.

Aucun compte `@example.test` (démo) ne doit exister en préproduction : ne jamais charger les fixtures.

---

## 10. Essai local (sans Dokploy)

`compose.preprod.build.yaml` construit les images sur place et publie `nginx` sur `127.0.0.1` ; il remplace le réseau `dokploy-network` par un réseau ordinaire. **Ne jamais l'utiliser sur le serveur.**

```bash
cp .env.preprod.dist .env.preprod.local      # fichier ignoré par git ; droits 600
# Renseigner : DEFAULT_URI=http://localhost:8080, TRUSTED_HOSTS=^localhost$,
# TRUSTED_PROXIES (sous-réseau du réseau Compose local), BASIC_AUTH, secrets, CONTACT_RECIPIENT
docker compose -f compose.preprod.yaml -f compose.preprod.build.yaml --env-file .env.preprod.local up -d --build
```

Validation syntaxique de la paire de fichiers (vérifiée localement avec des valeurs factices) :

```bash
docker compose -f compose.preprod.yaml -f compose.preprod.build.yaml --env-file <fichier-factice> config --quiet
```

Limites de l'essai : HTTP et non HTTPS, sans Traefik ; `HTTP_PORT` (défaut 8080) peut être pris sur le poste. Le paiement factice et Mailpit sont actifs. L'essai complet du déploiement local n'a pas été exécuté à ce jour.

---

## 11. Dépannage

| Symptôme | Cause probable | Action |
| --- | --- | --- |
| `target php: failed to solve: … chown -R www-data …` | Dokploy construit les images avec `compose.preprod.build.yaml` (ou un fichier qui contient `build:`) | Mettre `compose.preprod.yaml` seul dans Dokploy. |
| `required variable … is missing a value: … manquant` | variable obligatoire absente de l'onglet Environment | Ajouter la variable (§ 3.3), enregistrer, redéployer. |
| Image introuvable, `manifest unknown`, `pull access denied` | paquets GHCR privés, ou image pas encore publiée | Rendre les paquets publics ou enregistrer GHCR dans Dokploy (§ 5) ; vérifier que la publication a réussi. |
| `exec format error`, `no matching manifest` | serveur non amd64 | Seule l'architecture linux/amd64 est publiée (§ 5). |
| `Jeton CSRF invalide` à la connexion ou au paiement | `TRUSTED_PROXIES` faux : Symfony ne reconnaît pas Traefik comme proxy, donc ni HTTPS ni la bonne IP | Relire le sous-réseau (§ 3.3) et le comparer à `dokploy-network`. |
| 401 avec le bon mot de passe | `BASIC_AUTH` mal généré ou mal recopié | Régénérer la ligne (§ 3.3). |
| 502 Bad Gateway de Traefik | `nginx` pas sur `dokploy-network`, ou domaine pointant sur un autre port que 80 | Vérifier le domaine (service `nginx`, port 80). |
| Le site répond 200 sans mot de passe | incident grave | Arrêter le service dans Dokploy, puis investiguer. Le workflow tente déjà le retour arrière. |
| Le déploiement affiche `Sauvegarde refusee` | `BACKUP_MAX_MB` atteint | Libérer de la place dans `BACKUP_DIR` (après copie hors serveur). |
| `php` reste « unhealthy » | Symfony ne démarre pas, base injoignable, ou schéma non migré | Lire les journaux des services `php` et `migrate`. |
| Pas de résultat après 15 minutes | déploiement bloqué côté Dokploy | Consulter l'onglet Deployments de Dokploy. |

---

## 12. Limites connues

- **Coupure à chaque déploiement** : conteneurs recréés, pas de mise à jour sans interruption.
- **Sauvegardes sur le même serveur** : aucune protection contre la perte du serveur tant que la copie hors serveur n'est pas en place.
- **Restauration non testée** (§ 6.3).
- **Conteneurs voisins sur `dokploy-network`** : ils peuvent joindre `nginx` directement, sans passer par Traefik. Le mot de passe de `nginx` les protège, mais ils sont dans le sous-réseau de confiance : ils peuvent forger `X-Forwarded-*` et fausser l'IP vue par les limiteurs.
- **Jamais testé sur un vrai Dokploy** : ordre des réglages, option « Create env file », transmission de `COMPOSE_PROFILES`, endpoints de l'API utilisés par le workflow, nom des conteneurs.
- **Paiement factice actif** : quiconque franchit l'authentification basique peut « payer » sans rien débiter.
- **CSP en mode rapport seulement** (`docker/nginx/security-headers.conf`).
- **Adresses email dans les journaux** SMTP et dans le transport « failed ».
- **Système de fichiers** : `read_only` sur `php`, `nginx`, `worker`, `migrate` et `database` (écritures limitées à des `tmpfs` et aux volumes `uploads`, `media`, `sessions`, `share`, `database_data`). Le code de l'image est en lecture seule pour `www-data`.
- **Sessions et cache** : les sessions sont conservées entre déploiements (volume `sessions`), le cache compilé vient de l'image.

---

## 13. Checklist avant ouverture

À faire dans l'ordre. **Aucune ouverture sans l'accord explicite de l'utilisateur.**

- [ ] Environnement `preprod` configuré (§ 2.1) et approbation testée sur un lancement.
- [ ] Premier déploiement réussi (`done`), contrôle public 401 (§ 4.3).
- [ ] Paquets GHCR accessibles à Dokploy (§ 5).
- [ ] Domaine HTTPS actif sur le service `nginx`, port 80.
- [ ] `TRUSTED_PROXIES` = sous-réseau de `dokploy-network` ; une connexion depuis le navigateur réussit (pas de `Jeton CSRF invalide`) ; le cookie de session porte `Secure`.
- [ ] Le paiement factice aboutit (succès, refus, abandon) en HTTPS, et l'email de confirmation arrive dans Mailpit.
- [ ] Formulaire de contact : un message arrive à `CONTACT_RECIPIENT` ou dans Mailpit.
- [ ] Sauvegarde réalisée, copiée hors serveur, et **restauration testée** sur une copie (§ 6).
- [ ] Premier administrateur créé et connexion à `/admin` vérifiée (§ 9).
- [ ] Retour à une version (`image_sha`) testé une fois.
- [ ] Aucun compte de démo en base.
- [ ] Audit `auditeur-securite` de la stack (images, en-têtes, cookies, limiteurs, secrets).
- [ ] Limiteurs vérifiés depuis deux adresses IP.
