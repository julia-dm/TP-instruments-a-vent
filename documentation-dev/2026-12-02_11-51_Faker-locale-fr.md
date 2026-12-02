# Faker en locale française

- **Date** : 2026-12-02 11:51
- **Branche** : feature/05-data-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Modification de la configuration, rechargement des fixtures, rédaction de la fiche |
| verificateur | haiku | Lints, PHPUnit, `debug:config`, rechargement des fixtures — OK |

## Fichier(s) modifié(s)

- `config/packages/zenstruck_foundry.yaml` — modifié

## Résumé des changements

- Ajout de `faker: locale: fr_FR` sous `zenstruck_foundry` (bloc `when@dev`, repris par `when@test`).
- Fixtures rechargées : les clients aléatoires ont désormais des noms et e-mails français (ex. `roland.gregoire@example.org`) ; les comptes de démo connus sont inchangés.

## Raison

Demande de l'utilisateur, en cohérence avec la règle « tout en français » : la locale par défaut de Faker (`en_US`) produisait des noms anglais dans les données de démo de l'étape 5.

## Vérification

Verdict de `verificateur` : **OK** — `lint:yaml`, `lint:container`, `lint:twig` passent ; PHPUnit sans test (aucun test encore) ; `debug:config zenstruck_foundry faker` confirme `fr_FR` ; `doctrine:fixtures:load -n` OK.

## Mémoire

`.claude/MEMORY.md` mis à jour : point ouvert « locale Faker » retiré, décision ajoutée.

## Message de commit proposé

```
chore: Faker en locale fr_FR pour les données de démo
```
