# README : accès rapide et commandes Docker

- **Date** : 2026-12-02 10:49
- **Branche** : feature/04-datas-model

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | ajout de la section au README (tâche courte, sans délégation), rédaction de la fiche |

## Fichier(s) modifié(s)

- `README.md` — modifié
- `documentation-dev/2026-12-02_10-49_README-acces-rapide-docker.md` — créé

## Résumé des changements

- Ajout en tête du README d'un tableau des URL de dev : site Symfony via Nginx (`:8000`), phpMyAdmin (`:8080`), Mailpit (`:8025`), et mention du port MariaDB (`DB_HOST_PORT`).
- Ajout d'un bloc des commandes Docker principales : UID/GID sous WSL, démarrage, `DB_HOST_PORT`, état et logs, shell et commandes dans le conteneur `php`, arrêt, suppression des volumes.

## Raison

Besoin exprimé en session : disposer dès l'ouverture du README des liens et des commandes du quotidien. Documente aussi `DB_HOST_PORT` (point ouvert de la mémoire).

## Vérification

Sans objet (documentation uniquement). URL et ports vérifiés contre `compose.yaml`.

## Mémoire

`.claude/MEMORY.md` : « Points ouverts » (documentation de `DB_HOST_PORT`).

## Message de commit proposé

```
docs: ajoute au README les URL de dev et les commandes Docker principales
```
