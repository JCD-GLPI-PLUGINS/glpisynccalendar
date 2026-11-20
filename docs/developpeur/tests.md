---
title: Tests
parent: Documentation développeur
nav_order: 3
---

# Tests

Le dépôt n'a pas de CI : les contrôles se lancent à la main, depuis le dossier du plugin. Ils sont dans `tests/` et ne
s'exécutent qu'en ligne de commande.

| Fichier | Ce qu'il vérifie | A besoin de |
|---|---|---|
| `tests/banc.php` | Le comportement du plugin, de bout en bout, sur de faux agendas. | PHP seul. |
| `tests/glpi_classes.php` | Chaque classe du plugin se charge contre le vrai code de GLPI. | Les sources d'un GLPI. |
| `tests/glpi_appels.php` | Chaque classe, méthode, constante et fonction de GLPI appelée par le plugin existe dans ce GLPI, et n'y est pas dépréciée. | Les sources d'un GLPI. |

## Le banc d'essai

```
php tests/banc.php
```

Il remplace GLPI par de faux objets (base en mémoire, session, messagerie) et Microsoft et Google par de fausses
réponses : aucun réseau, aucune base, rien n'est écrit. Il lit dans `setup.php` la série de GLPI visée et contrôle ce
qui lui est propre. Code de sortie 0 si tout passe ; chaque échec est affiché avec ce qui a été obtenu.

Sous Windows, si PHP ne trouve pas sa configuration OpenSSL : `php tests/banc.php . chemin/vers/openssl.cnf`.

| Sujet | Ce qui est contrôlé |
|---|---|
| GLPI → agenda | Création, modification, réattribution, dates retirées, suppression, rien de renvoyé si rien n'a changé, rendez-vous supprimé dans l'agenda puis recréé. |
| Pannes et refus | Accès refusé, service en panne, connexion à corriger : attente sans limite, retour à la normale ; refus d'un élément : essais espacés puis retrait. |
| Agenda → GLPI | Import, modification, suppression, priorité à GLPI, sens « les deux », rendez-vous privés (trois réglages). |
| Connecteurs | Outlook (faux Microsoft Graph), Google Agenda (faux Google, vraie signature du jeton), invitation (iCalendar, mise à jour, annulation). |
| Techniciens | Une méthode par technicien, ajout et retrait, adresse ou identifiant de connexion, sortie des listes sans rien effacer. |
| Page de réglages | Blocs, listes avec adresses, sens, base absente ou incomplète, refus d'accès. |
| Documentation intégrée | Onglets, recherche, commandes, paragraphe ouvert par une erreur. |
| Série de GLPI | Version, bornes, jeton CSRF présent (GLPI 11) ou absent (GLPI 12), inclusions. |
| Dépôt | Pages de `docs/` titrées, liens et images internes valides, README, journal des changements, licence. |

## Les contrôles contre le code de GLPI

```
php tests/glpi_classes.php /chemin/vers/glpi .
php tests/glpi_appels.php  /chemin/vers/glpi .
```

`php -l` ne voit que la syntaxe. Une méthode redéfinie dont la signature ne correspond plus à celle de GLPI, ou une
propriété typée par GLPI redéclarée sans type, est une erreur fatale au chargement de la classe : `glpi_classes.php`
charge tout le plugin contre l'autoload de GLPI, sans base. `glpi_appels.php` relève par analyse du code ce que le
plugin appelle dans GLPI et le cherche par réflexion ; c'est lui qui montre ce qu'une nouvelle série de GLPI a retiré.

Résultat au 17/11/2026 : les 18 classes se chargent contre GLPI 11.0.12 et contre GLPI 12.0.0 ; aucun appel absent ni
déprécié dans la branche de chaque série (`PluginRpQrcode`, d'un autre plugin, est signalé absent : l'appel est
protégé par `class_exists`).

## Ce qui reste à vérifier à la main

Le banc ne remplace pas un essai réel. À la date de cette version de test :

| Point | État |
|---|---|
| Installation et page de réglages sur un GLPI 11 réel | Faits. |
| Invitation par e-mail sur un GLPI 11 réel | Faite : le mail d'invitation est reçu. L'affichage dans chaque logiciel d'agenda reste à contrôler. |
| Installation et page de réglages sur un GLPI 12 réel | Faites le 19/11/2026 sur le GLPI 12 de test (installation, activation, page de réglages) et sur un GLPI 12.0.0 vide, avec les autres plugins. |
| Échanges réels avec Microsoft Graph (application, permission, limitation à un groupe) | **À faire.** |
| Échanges réels avec Google Workspace (compte de service, délégation) | **À faire.** |
| Sens agenda → GLPI sur de vrais agendas | **À faire.** |

Parcours à suivre sur un GLPI de test, pour chaque méthode : **Tester la connexion**, **Tester l'accès** sur un
technicien, une tâche planifiée (elle arrive en moins de 5 minutes), un changement de dates, une réattribution, une
suppression.

## Avant de pousser

- `php -l` sur les fichiers touchés ;
- `php tests/banc.php` ;
- les deux contrôles contre le code du GLPI de la branche ;
- les fichiers sont en LF : contrôler avec `git ls-files --eol` ;
- une page de `docs/administrateur/` reprise de la documentation intégrée se corrige d'abord dans `inc/Help.php` ;
- appliquer la correction sur `GLPI_11` et sur `GLPI_12`.

## Publier une version

1. Monter `PLUGIN_GLPISYNCCALENDAR_VERSION` dans `setup.php` seulement si la base change, et écrire la section du
   `CHANGELOG.md`.
2. Si la base change : compléter `plugin_glpisynccalendar_install()` sans recréer les tables.
3. Mettre à jour le tableau des versions du `README.md` et de `docs/index.md`, sur les deux branches.
4. Pousser les deux branches, puis créer la release de chacune.
