# Préproduction publique : retrait de l'authentification basique

- **Date** : 2026-12-26 10:31
- **Branche** : feature/16-deploiement-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | retrait, documentation, tests locaux, fiche |

**Échecs et reprises** : premier essai local en échec (dossier de sauvegarde créé avec le mauvais propriétaire par le test), réussi dans les conditions du serveur.

## Fichier(s) modifié(s)

- `compose.preprod.yaml` — modifié
- `docker/nginx/preprod.conf` — modifié
- `.env.preprod.dist` — modifié
- `.github/workflows/deploy-preprod.yaml` — modifié
- `docs/devops/vps-preprod.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `docs/architecture/overview.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Plus de mot de passe devant le site ; variable `BASIC_AUTH` supprimée.
- Le contrôle final du déploiement attend 200 au lieu de 401.
- Le site reste non indexé ; `/admin` reste réservé à `ROLE_ADMIN`.

## Raison

Demande de l'utilisateur, après le premier déploiement réussi.

## Vérification

Agent `verificateur` non lancé (aucun code PHP modifié ; PHPUnit et lints passeront dans la CI). Session principale : actionlint et `compose config` OK, stack de préproduction démarrée en local, pages publiques en 200, `/admin` redirigé vers la connexion.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, Décisions).

## Message de commit proposé

```
feat: préproduction publique, sans authentification basique
```
