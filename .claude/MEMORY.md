# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-04** — Branche `feature/09-fake-payment` (non commité ; le nom de branche vise l'étape 10 mais porte l'étape 9). Étape 9 de `PLAN.md` terminée : `architecte` (ADR 0004) → `dev-symfony` → `migrations` → `testeur` + `auditeur-securite` (0 critique, 0 haute) → corrections → `verificateur` OK (247 tests). Workflow `order_process` (5 transitions), checkout `/commande`, espace `/compte/commandes`, annulation client, `OrderTransitioner::applyLocked()` à réutiliser pour `pay`. Prochaine étape : étape 10 (paiement factice) — y traiter la décrémentation atomique du stock (survente, M2 de l'audit) et la concurrence `pay`/`cancel`.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-12-01)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-02)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **les instruments à vent** — catalogue, fixtures et textes de démo porteront uniquement sur cette famille (2026-12-01).
- Public cible : **passionnés de musique, musiciens professionnels et amateurs curieux** (2026-12-01).
- Langue étrangère de la future traduction : **anglais** (le français reste la langue principale) (2026-12-01).

- Docker multi-poste (Mac arm64 + PC WSL2 amd64) : images officielles multi-architecture, sans `platform:` forcé. php-fpm tourne sous l'utilisateur non-root `app`, dont l'UID/GID se règle par `DOCKER_UID`/`DOCKER_GID` (1000 par défaut). Sous WSL, faire `export DOCKER_UID=$(id -u) DOCKER_GID=$(id -g)` puis reconstruire `php`. Choix de `gd` plutôt qu'`imagick` pour Liip (2026-12-01).

- Port hôte de MariaDB paramétrable par `DB_HOST_PORT` (3306 par défaut). Sur le PC WSL2, les ports 3306 (MySQL Windows) et 3307 sont pris : lancer `DB_HOST_PORT=33307 docker compose ...`. Le port interne `database:3306` ne change pas (2026-12-02).
- `strict_types` : exception acceptée pour `config/bundles.php` et `config/reference.php`, que Flex et Symfony réécrivent (2026-12-02).
- Classement : entité `Category` (liste plate, clé `int`, slug unique, gérable dans EasyAdmin), en ManyToOne obligatoire depuis `Product`. Sous-famille couverte : **les bois uniquement**. 6 types proposés : flûtes traversières, flûtes à bec, clarinettes, hautbois, bassons, saxophones (ADR 0001, 2026-12-02).
- Modèle de données (ADR 0002, 2026-12-02) : UUIDv7 affecté dans le constructeur (`BINARY(16)` sur MariaDB, paramètres typés `UuidType::NAME`). Clés `int` pour `Category` et `OrderItem`. Montants `INT UNSIGNED` en centimes, prix TTC. `OrderItem` en lecture seule, créé par `OrderItem::snapshot()`, avec `product_id` nullable `ON DELETE SET NULL`. Suppression des images Vich désactivée pour préserver l'historique. `Order` sans `setStatus()` public (marking store dédié à l'étape 9). Schéma : `docs/architecture/database-schema.md`.

- Faker en locale `fr_FR` pour les données de démo (`config/packages/zenstruck_foundry.yaml`) (2026-12-02).
- Panier (ADR 0003, 2026-12-04) : uniquement en session (clé `cart`, `[uuid RFC 4122 => quantité]`, 50 lignes max), anonyme autorisé, conservé à la connexion, vidé à la déconnexion (à confirmer). Quantité de 1 à `min(stock, 10)` (10 à confirmer), stock non réservé. Réconciliation à la lecture avec messages affichés. Compteur d'en-tête `CartCounter` via `emit('cart:updated')`. Aucune `Order` avant le checkout : à l'étape 9, `Order` créée en `cart` puis passée en `pending_payment` dans la même transaction.
- Authentification (2026-12-04) : CSRF stateless du squelette (les `<input name="_csrf_token">` écrits à la main portent `data-controller="csrf-protection"` ; un test fonctionnel doit simuler le cookie `csrf-token_<jeton>` ou passer l'en-tête `Origin`). `default_locale: fr`. `NotCompromisedPassword` omis (appel réseau). Nouvel inscrit sans rôle stocké (`ROLE_USER` via `getRoles()`). DTO `RegistrationData` mutable (requis par le composant Form).
- Tests (2026-12-04) : traits Foundry `ResetDatabase` + `Factories` (pas de dama). Helper `tests/Support/ConnexionTrait.php` : POST avec `Sec-Fetch-Site: same-origin` (CSRF stateless), purge du pool `cache.rate_limiter` à la création du client. Créer le client avant les factories. Base `app_test` : droits sur `app\_test%` par script d'init (volume neuf) ou à relancer à la main sur un volume existant (voir README).
- Commande et workflow (ADR 0004, 2026-12-04) : `state_machine` `order_process`, places issues de `OrderStatus::*`, transitions `checkout` (cart→pending_payment), `pay`, `ship`, `cancel` (cart|pending_payment→cancelled), `refund` (paid|shipped→refunded). Marking store `App\Workflow\OrderStatusMarkingStore` qui appelle la méthode privée `Order::changeStatus()` (qui affecte aussi `placedAt`). Gardes = invariants métier seulement, autorisations dans `OrderVoter`. Compte obligatoire au checkout (`/commande`), adresse copiée dans un embeddable `ShippingAddress` (`shipping_*`, pays FR/BE/LU/CH à confirmer), pas de carnet d'adresses, livraison gratuite, prix TTC. `OrderPlacer` : empreinte du panier, transaction, panier vidé après commit, sans verrou ni réservation de stock. Annulation client des `pending_payment` (à confirmer). Commande d'un autre client → 404. Fixtures via `OrderFactory::withTransitions()` et `MockClock`.

## Points ouverts

- Stack Docker validée sur le PC WSL2 amd64 le 2026-12-02 (5 services Up, `php` en `uid=1000(app)`). `DB_HOST_PORT` documenté dans le README (2026-12-02) ; à reprendre dans `docs/devops/docker-setup.md`.

- ~~Sous-familles à couvrir et éventuelle entité catégorie~~ : tranché le 2026-12-02 (bois uniquement, entité `Category`, ADR 0001).
- ~~Achat sans compte (invité)~~ : tranché le 2026-12-04 (compte obligatoire au checkout, ADR 0004).
- ~~Frais de port, TVA détaillée, adresse de livraison~~ : tranché le 2026-12-04 (livraison gratuite, TTC sans ventilation, adresse copiée dans la commande, ADR 0004). Confirmé par l'utilisatrice le 2026-12-04 : pays FR/BE/LU/CH, annulation client des `pending_payment` autorisée, pas de téléphone. Reste à trancher à l'étape 11 : remise en stock au `refund`, expiration des commandes `pending_payment` abandonnées (commande console + `cancel`).
- ~~Commandes de démo toutes à l'état `cart`~~ : résolu le 2026-12-04 (15 commandes passées par le workflow, 3 par état, datées par `MockClock`).
- Audit étape 9, à traiter à l'étape 10 : décrémentation atomique du stock (`UPDATE … WHERE stock >= :q`, nombre de lignes vérifié) dans la transaction de `pay` via `OrderTransitioner`, garde `pay` sur le stock, test de concurrence `pay`/`cancel` ; le subscriber `completed.pay` doit ignorer le contexte `source=fixtures` et garder l'échappement Twig des champs d'adresse dans l'e-mail. À l'étape 11 : CRUD `Order` en lecture seule (actions de workflow seulement), export CSV à neutraliser (`= + - @`). À l'étape 13 : `framework.trusted_hosts` / `server_name` nginx, `frame-ancestors 'self'`. Si la session passe un jour sur Redis : jeton d'idempotence au checkout (le verrou de session natif évite aujourd'hui le double POST).
- Audit étape 7, choix produit à trancher : (1) message « Un compte existe déjà… » à l'inscription (énumération des comptes : accepter, ou passer à une vérification par e-mail via Mailpit) ; (2) politique de mot de passe (8 caractères seulement : ajouter `Assert\PasswordStrength` local ?). L'énumération par temps de réponse à la connexion est acceptée tant que le throttling est actif.
- Audit étape 7, à traiter à l'étape 13 (préprod, agent `devops`) : `SYMFONY_TRUSTED_PROXIES` + `trusted_headers` derrière le reverse proxy (sinon cookie sans `Secure`, CSRF cassé, throttling par IP global), `cookie_secure: true` en `when@prod`, en-têtes HTTP de sécurité dans Nginx (`X-Frame-Options`, `nosniff`, `Referrer-Policy` sauf `no-referrer`, HSTS), `APP_SECRET` hors `.env`, `APP_ENV=prod`, pool `cache.rate_limiter` partagé si plusieurs instances. À l'étape 11 : `#[IsGranted('ROLE_ADMIN')]` sur le `DashboardController` et hachage du mot de passe dans le CRUD `User`.
- ~~Base de test `app_test`~~ : droits accordés le 2026-12-04 (script `docker/database/init/01-grant-test.sh`). Sur le PC WSL2, relancer le script une fois (volume déjà initialisé).
