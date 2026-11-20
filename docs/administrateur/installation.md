---
title: Installation et mise à jour
parent: Guide administrateur
nav_order: 1
---

# Installation et mise à jour

## Prérequis

| Composant | GLPI 11 (branche `GLPI_11`) | GLPI 12 (branche `GLPI_12`) |
|---|---|---|
| GLPI | 11.x | 12.0.x |
| Version du plugin | 1.0.x | 1.0.x (même numéro) |
| PHP | celui que demande GLPI 11 (8.2 ou plus) | 8.3 ou plus |
| Extensions PHP | `curl` et `openssl` | `curl` et `openssl` |

Il faut aussi :

- les **actions automatiques** de GLPI en service (cron du serveur) : c'est elles qui envoient les rendez-vous ;
- pour chaque technicien, une **adresse mail** dans GLPI qui est celle de son compte professionnel ;
- pour les invitations, les **notifications par courriel** de GLPI activées, avec une adresse d'expédition.

Le plugin OAuthSSO n'est **pas** nécessaire. S'il est installé, son application Microsoft peut être reprise.

## Installer

1. Prenez la branche qui correspond à votre GLPI (`GLPI_11` ou `GLPI_12`) : une version prévue pour une série de
   GLPI ne s'installe pas sur une autre.
2. Copiez le dossier dans `plugins` : il doit s'appeler `glpisynccalendar`.
3. **Configuration → Plugins** : **Installer**, puis **Activer** le plugin **GLPI Sync Calendar**.

L'installation crée quatre tables (techniciens, correspondance des rendez-vous, file d'attente, journal) et l'action
automatique **ProcessQueue**, toutes les 5 minutes. Aucun droit de profil n'est créé : les réglages sont ouverts à qui
peut modifier la configuration de GLPI.

Les réglages sont ensuite dans **Configuration → Générale → onglet GLPI Sync Calendar**, ou par le lien *Configurer* de
la liste des plugins.

## Mettre à jour

1. Remplacez le dossier `plugins/glpisynccalendar` par celui de la nouvelle version.
2. Si GLPI affiche le plugin *À mettre à jour* : **Configuration → Plugins**, **Mettre à jour**, puis **Activer**.

En ligne de commande : `php bin/console plugin:install glpisynccalendar --force`, puis
`php bin/console plugin:activate glpisynccalendar` (en tant qu'utilisateur du serveur web).

Les tables ne sont jamais recréées : techniciens choisis, rendez-vous déjà posés et réglages sont conservés. Une colonne
ajoutée par une mise à jour des fichiers est créée d'elle-même, à l'ouverture de la page de réglages ou au passage de
l'action automatique.

Depuis une version antérieure au 16/11/2026 (liaison individuelle des comptes) : **désinstallez** le plugin puis
**réinstallez-le**. Ses tables ont changé et les anciennes sont retirées.

## Passer de GLPI 11 à GLPI 12

Après la mise à jour de GLPI, remplacez le dossier du plugin par celui de la branche `GLPI_12` (même numéro de version), puis
cliquez **Mettre à jour**. Les tables et les réglages sont les mêmes dans les deux versions.

## Désinstaller

**Configuration → Plugins** : **Désactiver**, puis **Désinstaller**. Les tables du plugin, ses réglages (secret et clé
compris) et son action automatique sont supprimés. Les rendez-vous déjà posés dans les agendas y restent.
