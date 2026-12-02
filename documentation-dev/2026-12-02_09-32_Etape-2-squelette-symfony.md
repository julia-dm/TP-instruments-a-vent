# Étape 2 — Squelette Symfony 7.4 LTS

- **Date** : 2026-12-02 09:32
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, diagnostic du conflit de port 3306, ajout de `strict_types`, rédaction de la fiche, mise à jour de `PLAN.md` et de la mémoire |
| dev-symfony | sonnet | 1ʳᵉ tentative, interrompue par l'utilisatrice : elle n'a laissé que le port hôte de MariaDB paramétrable dans `compose.yaml` |
| dev-symfony | sonnet | Reprise : squelette Symfony 7.4.25 LTS `webapp` (PHP 8.5.13) généré dans le conteneur `php`, `.env` configuré, stack validée sur WSL2 — OK |
| verificateur | haiku | Linters et PHPUnit OK ; `declare(strict_types=1)` absent de 6 fichiers générés |
| verificateur | haiku | Nouveau passage après ajout de `strict_types` — OK |

**Échecs et reprises** :
- 1ʳᵉ tentative de `dev-symfony` arrêtée par l'utilisatrice. Cause probable : le port 3306 de l'hôte est occupé par un `mysqld` Windows.
- Le port hôte 3307 est lui aussi occupé côté Windows, donc la stack est lancée avec `DB_HOST_PORT=33307`.
- Au premier `docker compose up`, `php`, `nginx` et `phpmyadmin` n'ont pas démarré ; un second `up -d` a suffi.
- `strict_types` manquait dans des fichiers générés : la session principale l'a ajouté dans 4 fichiers. `config/bundles.php` et `config/reference.php` restent sans, car Flex et Symfony les réécrivent.

## Fichier(s) modifié(s)

- `compose.yaml` — modifié (port hôte MariaDB : `${DB_HOST_PORT:-3306}`)
- `.gitignore` — modifié (blocs Symfony ajoutés à la suite de l'existant)
- `composer.json` — créé (avec `extra.symfony.docker=false`)
- `composer.lock` — créé
- `symfony.lock` — créé
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `.editorconfig` — créé
- `importmap.php` — créé
- `phpunit.dist.xml` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `config/` — créé (configuration générée par Symfony Flex)
- `config/preload.php` — créé (puis ajout de `strict_types`)
- `src/Kernel.php` — créé (puis ajout de `strict_types`)
- `public/index.php` — créé (puis ajout de `strict_types`)
- `tests/bootstrap.php` — créé (puis ajout de `strict_types`)
- `assets/`, `templates/`, `migrations/`, `translations/` — créés (squelette)
- `PLAN.md` — modifié (étape 2 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Squelette `symfony/skeleton:7.4.*` puis `composer require webapp`, exécutés dans le conteneur `php`. Les fichiers existants du dépôt sont préservés.
- `extra.symfony.docker=false` empêche les recettes Flex d'ajouter un `compose.yaml` ou un `compose.override.yaml` concurrent.
- `.env` :
  - `DATABASE_URL` pointe vers `database:3306` (MariaDB 11.4) ;
  - `MAILER_DSN=smtp://mailer:1025` ;
  - `APP_SECRET` reçoit une valeur factice de dev.
  - Les variables injectées par Docker priment.
  - `.env.local` est ignoré par git.
- Le port hôte de MariaDB est paramétrable par `DB_HOST_PORT` (3306 par défaut).
- Premier test de la stack sur WSL2 amd64 :
  - les 5 services sont Up ;
  - `php` tourne en `uid=1000(app)` ;
  - les fichiers générés appartiennent à l'utilisateur 1000 ;
  - `dbal:run-sql "SELECT 1"` renvoie 1.
- Les bundles de l'étape 3 ne sont pas encore installés.

## Raison

Étape 2 de `PLAN.md` : disposer d'un squelette Symfony 7.4 LTS opérationnel dans Docker avant l'installation des bundles.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` (1 fichier) et `lint:yaml` (24 fichiers) passent.
- PHPUnit 13.4.8 : « No tests executed » (pas encore de test).
- `http://localhost:8000` répond 404 avec la page Symfony « Welcome to Symfony! », ce qui est attendu tant qu'il n'y a aucune route.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions (port hôte MariaDB), Points ouverts (test WSL2 validé).

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS webapp et configuration .env pour MariaDB/Mailpit

- Génération dans le conteneur php (symfony/skeleton 7.4 + webapp)
- extra.symfony.docker=false pour préserver notre compose.yaml
- Port hôte MariaDB paramétrable via DB_HOST_PORT (conflit avec MySQL Windows)
- declare(strict_types=1) ajouté aux fichiers générés maintenus

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
