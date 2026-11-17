---
title: Dépannage
parent: Guide administrateur
nav_order: 9
---

# Dépannage

Le premier réflexe : la partie **3. Suivi** de la page de réglages. Elle donne, pour chaque technicien, sa dernière
erreur, et pour l'ensemble le nombre d'éléments en attente d'envoi.

## Une tâche n'arrive pas dans l'agenda

Dans l'ordre :

1. La tâche a des **dates** et un **technicien** (pas un groupe).
2. Le technicien est dans la liste d'une méthode, et son état dans le suivi n'est pas « Adresse mail manquante ».
3. L'action automatique tourne : **Configuration → Actions automatiques → ProcessQueue**, date de dernière exécution
   de moins de 5 minutes. Si elle date, c'est le cron de GLPI qui ne tourne pas : aucun plugin n'y peut rien.
4. **Tester l'accès** (ou **Envoyer une invitation de test**) sur ce technicien : le message dit ce que répond le
   fournisseur.

## Le nombre d'éléments en attente ne baisse pas

| Cause | Ce que fait le plugin | À faire |
|---|---|---|
| Le service ne répond pas (panne, coupure réseau) | Nouvel essai toutes les 5 minutes, sans limite | Attendre |
| La connexion est à corriger (secret expiré, clé refusée) | Nouvel essai toutes les 5 minutes, sans limite | Corriger le bloc de la méthode, puis **Tester la connexion** |
| Le fournisseur refuse l'accès à l'agenda du technicien | Nouvel essai toutes les 15 minutes, sans limite | Accorder le droit chez le fournisseur ; tout repart seul |
| L'action automatique ne tourne pas | Rien ne part | Remettre en service le cron de GLPI |

Dans ces trois premiers cas, rien n'est perdu : les éléments attendent et repartent d'eux-mêmes.

## Un rendez-vous est refusé

Quand le fournisseur refuse **un** rendez-vous (et non l'accès), il est retenté après 5, 10, 20 et 40 minutes, puis
toutes les heures. Au bout de 7 jours il est retiré de la file, avec une ligne dans « Dernières erreurs ».

## « Tester la connexion » échoue

Le message reprend la réponse de Microsoft ou de Google, et le bouton **Voir la solution** ouvre la documentation sur le
paragraphe qui l'explique. Les erreurs courantes sont aussi en bas de chaque page :
[Outlook, application dédiée](outlook-application-dediee.md), [Outlook, OAuthSSO](outlook-oauthsso.md),
[Google Agenda](google-agenda.md), [invitation](invitation.md).

« Tester la connexion » porte sur les valeurs **enregistrées** : enregistrez avant de tester.

## Après la limitation à un groupe, « Tester la connexion » signale la permission absente

C'est normal avec le rôle Exchange : la permission a été retirée d'Entra, et Entra ne connaît pas les droits donnés
dans Exchange. Seul **Tester l'accès** sur un technicien compte. Voir
[Outlook : limiter l'accès](outlook-limiter-acces.md).

## Un technicien est « Adresse mail manquante »

Sa fiche GLPI n'a pas d'adresse mail par défaut, et son identifiant n'a pas la forme d'une adresse. Renseignez
l'adresse de son compte professionnel.

## Le rendez-vous supprimé dans l'agenda ne revient pas

En sens « GLPI → agenda », GLPI ne lit pas les agendas : il ne sait pas que le rendez-vous a disparu. Il le renvoie à
la prochaine **modification de la tâche**. « Renvoyer les tâches à venir » ne renvoie pas une tâche déjà envoyée et
inchangée. En sens « les deux », le rendez-vous revient de lui-même.

## La base du plugin n'est pas en place

La page de réglages l'indique quand les tables manquent (fichiers copiés sans installation, ou version antérieure au
16/11/2026) : désinstallez puis réinstallez le plugin.

## Journaux

| Où | Contenu |
|---|---|
| Page de réglages, « Dernières erreurs » | Journal du plugin : refus, connexions à corriger, éléments retirés. Gardé 30 jours. |
| Configuration → Actions automatiques → ProcessQueue → Journaux | Le résumé de chaque passage : éléments traités, en attente, en erreur, agendas lus, durée. |
| `files/_log/glpisynccalendar.log` | Mise en file impossible, mise à jour de la base impossible. |
| `files/_log/php-errors.log` | Erreurs PHP de GLPI et des plugins. |
