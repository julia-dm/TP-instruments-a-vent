# Démarrage de la stack Docker en local sur le PC WSL2

- **Date** : 2026-12-15 20:25
- **Branche** : prepaToDev

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic du port 3306, surcharge compose locale, installation des dépendances, remise à zéro de la base de dev, rédaction de la fiche |

**Échecs et reprises** : premier démarrage en échec (port hôte 3306 pris par MySQL Windows) ; puis `worker` en boucle de redémarrage et site en erreur (dossier `vendor/` absent) ; puis erreur 500 (base de dev au schéma du 2026-11-28, migration inconnue du code).

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `compose.override.yaml` — créé (non versionné)

## Résumé des changements

- `compose.override.yaml` local (ignoré par Git) : MariaDB publiée sur `127.0.0.1:33307` (`ports: !override`, toujours surchargeable par `DB_HOST_PORT`) ; lu automatiquement par `docker compose`, quel que soit le terminal.
- `.gitignore` : ajout de `/compose.override.yaml`.
- `export DB_HOST_PORT=33307` ajouté à `~/.bashrc` (hors dépôt), puis retiré : devenu inutile avec la surcharge.
- `composer install` dans le conteneur `php` (vendor absent dans ce clone).
- Base `app` supprimée et recréée, 3 migrations appliquées, fixtures chargées (36 produits, 15 commandes, 7 utilisateurs).
- Droits sur `app\_test%` accordés en lançant une fois `docker/database/init/01-grant-test.sh` dans le conteneur `database` (volume antérieur au script) : sans eux, PHPUnit échouait à `doctrine:database:create`.

## Raison

Permettre un `docker compose up -d` sans variable d'environnement sur le PC WSL2, où 3306 et 3307 sont pris, sans changer la configuration versionnée (Mac).

## Vérification

Suite PHPUnit complète : OK (611 tests, 1963 assertions). Contrôle manuel : 6 services démarrés, `/`, `/catalogue`, `/la-maison`, `/connexion` en 200, miniature Liip servie en `image/jpeg`, migrations à jour.

## Mémoire

`.claude/MEMORY.md` mis à jour (décision Docker multi-poste : `compose.override.yaml` local).

## Message de commit proposé

```
chore: ignorer compose.override.yaml pour les surcharges Docker propres au poste
```
