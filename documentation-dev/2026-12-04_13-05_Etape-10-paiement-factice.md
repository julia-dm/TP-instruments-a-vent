# Étape 10 — Paiement factice

- **Date** : 2026-12-04 13:05
- **Branche** : featurre/10-fake-payment

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil de 4 choix produit, reformulation de CLAUDE.md §4.4 (accord de l'utilisatrice), rédaction de la fiche, mise à jour de la mémoire et de `PLAN.md` |
| architecte | opus | ADR 0005 : passerelle extensible, stock atomique dans la transaction de `pay`, e-mail en outbox Messenger, service `worker`, plan d'implémentation et plan de tests |
| dev-symfony | sonnet | Implémentation de l'ADR (passerelle, processeur, contrôleurs, subscriber, stock, e-mail, voter) ; essai manuel de bout en bout avec livraison dans Mailpit |
| devops | sonnet | Service `worker` (`messenger:consume async`, ancre commune avec `php`), section README, création de `docs/devops/docker-setup.md` |
| testeur | sonnet | 71 tests et réparation de `OrderWorkflowTest` ; 2 défauts signalés (500 au lieu de 404 sans passerelle `fake`, alias de l'interface présent dans le locator) |
| auditeur-securite | opus | Audit avec essais réels (survente en parallèle, rollback, IDOR, CSRF, injection dans l'e-mail) : 0 critique, 1 haute, 1 moyenne, 4 basses |
| dev-symfony | sonnet | Reprise : H1, défauts 1 et 2 de `testeur`, B2 (nouvelle tentative sur verrou), B4 (correction de l'ADR) ; remise à zéro des données de dev |
| devops | sonnet | Reprise : M1 (ports de dev sur `127.0.0.1`, variable `DEV_BIND_ADDRESS`), B1 (documentation des messages en échec) |
| testeur | sonnet | 9 tests complémentaires (nouvelle tentative, passerelle vide, contenu du locator) |
| verificateur | haiku | PHPUnit OK deux fois (327 tests, 1024 assertions), lints, schémas, migrations, workflow, conteneur, compose et contrôles statiques OK : verdict OK |

**Échecs et reprises** :
- `OrderWorkflowTest` a cassé, comme prévu : `pay` est désormais interdit hors transaction. `testeur` l'a réparé.
- Reprises de `dev-symfony` et `devops` après l'audit et les défauts signalés par `testeur`.
- La session principale a demandé à `dev-symfony` de redémarrer le worker, qui avait été lancé avant les changements de configuration du mailer.
- Les données de dev modifiées par l'audit (commandes payées, stocks, champs piégés, e-mails) ont été remises à zéro : fixtures rechargées, `messenger_messages` et Mailpit vidés.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0005-paiement-factice.md` — créé
- `CLAUDE.md` — modifié
- `.env` — modifié
- `.env.dev` — modifié
- `.env.test` — modifié
- `compose.yaml` — modifié
- `README.md` — modifié
- `docs/devops/docker-setup.md` — créé
- `config/packages/mailer.yaml` — modifié
- `config/packages/csrf.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Payment/PaymentGatewayInterface.php` — créé
- `src/Payment/PaymentRedirect.php` — créé
- `src/Payment/PaymentOutcome.php` — créé
- `src/Payment/PaymentGatewayLocator.php` — créé
- `src/Payment/PaymentGatewayUnavailableException.php` — créé
- `src/Payment/PaymentProcessor.php` — créé
- `src/Payment/Fake/FakePaymentGateway.php` — créé
- `src/Service/StockDecrementer.php` — créé
- `src/Mailer/OrderConfirmationMailer.php` — créé
- `src/EventSubscriber/OrderPaidSubscriber.php` — créé
- `src/Exception/InsufficientStockException.php` — créé
- `src/Workflow/OrderTransitionContext.php` — créé
- `src/Controller/PaymentController.php` — créé
- `src/Controller/FakePaymentController.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Security/Voter/OrderVoter.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `templates/payment/fake_gateway.html.twig` — créé
- `templates/emails/order_confirmation.html.twig` — créé
- `templates/emails/order_confirmation.txt.twig` — créé
- `templates/account/order_show.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Support/PaiementTrait.php` — créé
- `tests/Unit/PaymentGatewayLocatorTest.php` — créé
- `tests/Unit/FakePaymentGatewayTest.php` — créé
- `tests/Unit/PaymentProcessorTest.php` — créé
- `tests/Integration/StockDecrementerTest.php` — créé
- `tests/Integration/PaymentProcessorIntegrationTest.php` — créé
- `tests/Integration/PaymentGatewayLocatorConteneurTest.php` — créé
- `tests/Integration/OrderConfirmationMailerTest.php` — créé
- `tests/Integration/OrderWorkflowTest.php` — modifié
- `tests/Integration/OrderVoterTest.php` — modifié
- `tests/Functional/PaiementFactifTest.php` — créé
- `tests/Functional/PasserelleInactiveTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Choix produit confirmés par l'utilisatrice :**
  - stock insuffisant au paiement : la commande reste `pending_payment` avec un message, rien n'est décrémenté ;
  - produit supprimé : paiement refusé ; produit seulement désactivé : paiement accepté si le stock suffit ;
  - « Échec » : retour au récapitulatif de la commande avec un message et la possibilité de réessayer. CLAUDE.md §4.4 a été reformulé en ce sens ;
  - expéditeur : `Souffle & Anche <commandes@souffle-anche.test>` (`MAILER_FROM`).
- **Passerelle extensible :**
  - `PaymentGatewayInterface` (`start(Order): PaymentRedirect`), choisie par `PAYMENT_GATEWAY` à travers un locator tagué ;
  - `PaymentProcessor` commun (`start`, `confirm`, `abandon`, `fail`) et résultats `PaymentOutcome` ;
  - Stripe pourra s'ajouter (implémentation + consommateur `RemoteEvent`) sans toucher aux contrôleurs.
- **Parcours :**
  - bouton « Payer » sur le détail d'une commande `pending_payment` (voter `ORDER_PAY`, CSRF `order-pay`) ;
  - page `/paiement-factice/{id}`, signalée comme démonstration, sans aucun champ de carte, avec 3 boutons POST (CSRF `fake-payment`) : Succès (`pay`), Échec (aucune transition), Abandon (`cancel`) ;
  - la commande d'un autre client renvoie 404.
- **Stock et e-mail :**
  - `OrderPaidSubscriber` est abonné à `workflow.order_process.completed.pay`. Il s'exécute dans la transaction de `OrderTransitioner::applyLocked()` ;
  - stock : `UPDATE … WHERE stock >= :q` produit par produit, dans l'ordre des identifiants, avec contrôle du nombre de lignes modifiées. Au premier échec, l'exception provoque un rollback complet ;
  - e-mail `TemplatedEmail` (HTML + texte, contexte en scalaires) mis en file par Messenger dans la même transaction (outbox), puis rendu et envoyé par le nouveau service `worker` vers Mailpit ;
  - aucun effet en contexte `source=fixtures`.
- **Corrections après audit et tests :**
  - **H1 :** `PAYMENT_GATEWAY` est vide dans `.env` et vaut `fake` seulement dans `.env.dev` et `.env.test`. Une passerelle vide ou inconnue donne un 404 sur la fausse banque et le message « Le paiement est momentanément indisponible. », jamais un faux paiement ni une erreur 500 ;
  - **défauts de `testeur` :** passerelle résolue à l'usage (`#[AutowireServiceClosure]`), et alias de l'interface retiré du locator ;
  - **B2 :** une nouvelle tentative sur `RetryableException`, puis « veuillez réessayer » ;
  - **B4 :** ADR corrigé (le rendu de l'e-mail se fait dans le worker) ;
  - **M1 :** ports de dev publiés sur `127.0.0.1` (`DEV_BIND_ADDRESS`) ;
  - **B1 :** purge des messages en échec documentée.

## Raison

Étape 10 de `PLAN.md` : paiement simulé conforme à CLAUDE.md §4.3 et §4.4, avec décrémentation du stock et e-mail de confirmation déclenchés par `completed.pay`. L'étape traite aussi le risque de survente et la concurrence `pay`/`cancel` relevés par l'audit de l'étape 9.

## Vérification

Verdict de `verificateur` : **OK**.
- **Tests :** PHPUnit lancé deux fois, 327 tests, 1024 assertions, 0 échec et 0 test incomplet.
- **Lints et schéma :** lints conteneur, Twig (19 fichiers) et YAML (33 fichiers) OK ; schémas dev et test OK ; aucune migration en attente.
- **Branchements :** seule `FakePaymentGateway` porte le tag `app.payment_gateway`, et `OrderPaidSubscriber` est bien abonné (stock, priorité 10, puis e-mail, priorité -10).
- **Docker :** 6 services Up, ports sur `127.0.0.1`, worker sans erreur.
- **Contrôles statiques :** aucun `setStatus`, aucun `float`, aucun `fetch()`, aucun `|raw` ; journaux sans données personnelles.
- **Données :** base de dev propre (36 produits, 15 commandes, file vide), Mailpit vide.

Vérifié en réel par l'audit :
- survente : 4 paiements parallèles sur la dernière unité donnent un seul `paid` et un seul e-mail ;
- rollback complet en cas d'échec sur un produit ;
- outbox : aucun e-mail quand le paiement échoue ;
- échappement HTML et absence d'injection d'en-têtes dans l'e-mail.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour, ligne « Décisions » de l'ADR 0005 ajoutée par `architecte`, décisions et points ouverts complétés. `PLAN.md` : cases de l'étape 10 cochées. `CLAUDE.md` §4.4 reformulé (bouton Échec), avec l'accord de l'utilisatrice.

## Message de commit proposé

```
feat: paiement factice (passerelle extensible, stock atomique, e-mail de confirmation)

ADR 0005, PaymentGatewayInterface + FakePaymentGateway, FakePaymentController
(succès / échec / abandon), décrémentation atomique du stock et e-mail en
outbox Messenger sur completed.pay, service worker ; durcissement après audit
(passerelle explicite, ports de dev sur 127.0.0.1, retry sur verrou) ; 80 tests.
```
