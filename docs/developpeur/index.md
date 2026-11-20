---
title: Documentation développeur
nav_order: 4
has_children: true
permalink: /developpeur/
---

# Documentation développeur

Pour qui reprend le code du plugin. Clé technique : `glpisynccalendar` (dossier, tables, réglages) ; nom affiché :
« GLPI Sync Calendar » ; préfixe des classes : `PluginGlpisyncCalendar`.

| Page | Contenu |
|---|---|
| [Architecture](architecture.md) | Fichiers, classes, crochets GLPI, trajet d'une tâche jusqu'à l'agenda (schéma), natures d'erreur |
| [Données](donnees.md) | Tables, réglages, secrets, action automatique, délais |
| [Tests](tests.md) | Le banc d'essai, les contrôles contre le code de GLPI, ce qui reste à vérifier à la main, publier une version |

## Deux branches, deux versions de GLPI

| Branche | GLPI | Version | Particularités |
|---|---|---|---|
| `GLPI_11` | 11.x | 1.0.x | Branche par défaut ; cette documentation est lue depuis son dossier `docs/`. Jeton CSRF de GLPI dans le formulaire (`_glpi_csrf_token`) et dans les appels de la page (`X-Glpi-Csrf-Token`) ; crochet `csrf_compliant` ; `include` de `inc/includes.php` dans `front/` et `ajax/`. |
| `GLPI_12` | 12.0.x | 1.0.x | Plus de jeton CSRF : GLPI 12 contrôle l'origine de la requête (`Sec-Fetch-Site`, `Origin`), il suffit que les appels soient des POST de la même origine. Plus de crochet `csrf_compliant`, plus d'`include` de `inc/includes.php`, PHP 8.3 au minimum. |

Tout le reste est identique : mêmes classes, mêmes tables, mêmes réglages, même documentation. Le refus d'accès passe
dans les deux branches par `Glpi\Exception\Http\AccessDeniedHttpException` (`Html::displayRightError()` est dépréciée
en GLPI 11 et supprimée en GLPI 12).

Toute correction se fait sur les **deux** branches.

## Ce qu'il faut savoir avant de toucher au code

- Les classes sont dans `inc/`, un fichier par classe ou par famille, chargées par `inc/bootstrap.php` (pas par
  l'autoload de GLPI : les fichiers ne s'appellent pas `*.class.php`). Un nouveau fichier s'ajoute à la liste de
  `bootstrap.php`, **avant** le code qui en dépend.
- Aucun réglage ni aucune action côté technicien : pas d'onglet dans les préférences, pas de compte à relier. Ce
  qu'une application a le droit de faire se règle chez le fournisseur.
- Comptes d'entreprise seulement.
- Le plugin ne dépend ni de RP, ni de Gestion, ni d'OAuthSSO : présents, ils sont utilisés ; absents, il fonctionne.
- Toute explication destinée à l'administrateur va dans `inc/Help.php` (la documentation intégrée), pas dans la page
  de réglages, qui ne porte que les réglages.
