# Préproduction sur Dokploy, déployée par GitHub Actions

- **Date** : 2026-12-26 08:23
- **Branche** : feature/16-deploiement-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, relecture, corrections de la documentation, fiche |
| devops | sonnet | workflow de déploiement, stack et images durcies, tests locaux |
| auditeur-securite | opus | audit : aucune faille critique, 2 points hauts, 6 moyens, 7 bas |
| devops | sonnet | corrections de l'audit |
| redacteur-docs | haiku | documentation Dokploy |
| verificateur | haiku | OK |

**Échecs et reprises** : cible changée en cours de route (SSH vers un VPS, puis Dokploy) ; `deploy.sh` abandonné à la demande de l'utilisateur ; construction de l'image en échec sur le serveur de l'utilisateur, non reproduite en local ni dans la CI, cause inconnue (le serveur ne doit plus construire).

## Fichier(s) modifié(s)

- `.github/workflows/deploy-preprod.yaml` — créé
- `.github/workflows/ci.yaml` — modifié
- `compose.preprod.yaml` — modifié
- `compose.preprod.build.yaml` — créé
- `docker/Dockerfile.prod` — modifié
- `docker/nginx/preprod.conf` — modifié
- `docker/php/php.prod.ini` — modifié
- `docker/php/php-fpm.prod.conf` — modifié
- `config/packages/framework.yaml` — modifié (commentaire)
- `.env.preprod.dist` — modifié
- `.dockerignore` — modifié
- `docs/devops/vps-preprod.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `docs/architecture/overview.md` — modifié
- `README.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Workflow manuel, seulement depuis `main` du fork `mikhawa/Mediator-eiji` : CI, images sur GHCR, analyse Grype, approbation, API Dokploy, contrôle public, retour arrière automatique.
- Stack : conteneurs en lecture seule, limites de ressources, base sur réseau interne, images par digest, sessions persistantes.
- Mot de passe du site imposé par nginx (`BASIC_AUTH`) ; sauvegarde de la base avant chaque migration, dans un dossier du serveur.

## Raison

Demande de l'utilisateur : préproduction installée par GitHub Actions, Docker amélioré pour la production, serveur Dokploy.

## Vérification

`verificateur` : OK (769 tests, lints, schéma, actionlint, construction des deux images). Déploiement et retour arrière testés en local contre une imitation de l'API Dokploy.
Non testé : vrais Dokploy, GHCR et GitHub Actions (workflow de déploiement), restauration d'une sauvegarde, serveur ARM.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, À faire, Décisions).

## Message de commit proposé

```
docs: préproduction Dokploy, fiche et mémoire
```
