# Annulation de la refonte « atelier de luxe »

- **Date** : 2026-12-08 14:26
- **Branche** : feature/styles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Choix de l'état cible avec l'utilisatrice, reconstitution de la feuille de style de la première refonte, restauration, rédaction de la fiche |
| verificateur | haiku | cache:clear, lint:container, lint:twig, lint:yaml, PHPStan, cs-check, PHPUnit, contrôles HTTP : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/styles/app.css` — modifié (retour à la version de la première refonte)
- `templates/catalogue/index.html.twig` — modifié (retour à HEAD, enveloppe `page-header` retirée)

## Résumé des changements

- L'utilisatrice a choisi de revenir à la première refonte (2026-12-08 13:27) et de conserver les 12 photos CC0.
- La feuille de style de la première refonte n'était ni commitée ni sauvegardée. Elle a été reconstituée à partir des commandes enregistrées de l'agent `dev-symfony` d'origine (son `cat > app.css` puis ses deux corrections). L'empreinte AssetMapper servie (`app-mkMzvgH.css`) est identique à celle de la première refonte, ce qui confirme une restauration à l'octet près.
- Les 12 gabarits de la première refonte, les photos, `AppStory`, `.gitignore` et `docs/credits-images.md` sont inchangés.

## Raison

Le rendu « atelier de luxe » ne plaisait pas à l'utilisatrice.

## Vérification

`verificateur` : OK. cache:clear OK, lint:container OK, lint:twig 24 fichiers valides, lint:yaml 33 fichiers valides, PHPStan niveau 8 sans erreur, cs-check 0 fichier à corriger, PHPUnit 496 tests / 1427 assertions. CSS servi sans `page-header` ni `--brosse`, miniature Liip `product_thumb/clarinette.jpg` servie en image/jpeg.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
feat: refonte visuelle de la boutique (thème laiton/anthracite) et photographies d'instruments CC0 (Wikimedia Commons), avec crédits
```
