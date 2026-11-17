---
title: Vos tâches GLPI dans votre agenda
parent: Guide utilisateur
nav_order: 1
---

# Vos tâches GLPI dans votre agenda

## Ce qui crée un rendez-vous

| Dans GLPI | Dans votre agenda |
|---|---|
| Une **tâche de ticket** dont vous êtes le technicien, avec une date de début et une durée | Un rendez-vous « [GLPI] Ticket 55380 - Titre du ticket » |
| Un **événement de planning** à votre nom (Assistance → Planning) | Un rendez-vous « [GLPI] Nom de l'événement » |

Le rendez-vous arrive au passage suivant de l'action automatique de GLPI : **moins de 5 minutes** en temps normal.

## Ce que contient le rendez-vous

Pour une tâche de ticket :

- le **client** (l'entité du ticket) ;
- le **numéro et le titre** du ticket, puis la description de la tâche ;
- le lien **Faire signer le rapport et les bons de livraison**, si le plugin RP est installé : il ouvre la page mobile
  du ticket, après connexion à GLPI ;
- le lien **Ouvrir le ticket dans GLPI**.

Pour un événement de planning : sa description et un lien vers le planning GLPI.

Les dates sont celles de la tâche. Une tâche dont la fin n'est pas après le début donne un rendez-vous de 30 minutes.

## Quand la tâche change

| Dans GLPI | Dans votre agenda |
|---|---|
| Les dates, la durée ou la description changent | Le rendez-vous est mis à jour |
| La tâche passe à un autre technicien | Le rendez-vous est retiré de votre agenda, et créé dans le sien s'il est synchronisé |
| Les dates de la tâche sont retirées | Le rendez-vous est retiré |
| La tâche est supprimée | Le rendez-vous est retiré |

Deux tâches au même moment donnent deux rendez-vous : rien n'est retiré parce que deux créneaux se chevauchent.

## Selon la méthode choisie pour vous

L'administrateur vous a rattaché à l'une des trois méthodes.

| | Outlook ou Google Agenda | Invitation par e-mail |
|---|---|---|
| Arrivée du rendez-vous | Écrit directement dans votre agenda | Vous recevez un mail d'invitation. Outlook l'inscrit à l'agenda dès sa réception ; Google Agenda le fait selon votre réglage « Ajouter les invitations à mon agenda » |
| Tâche modifiée | Le rendez-vous est mis à jour | La même invitation est renvoyée : l'agenda met à jour le rendez-vous, sans en créer un second |
| Tâche supprimée, sans dates, ou passée à un collègue | Le rendez-vous est retiré | Vous recevez un mail d'annulation |
| Réponse attendue de vous | Aucune | Aucune : accepter ou refuser l'invitation ne change rien dans GLPI |

## Si vous touchez au rendez-vous dans votre agenda

Le rendez-vous vient de GLPI : c'est la tâche GLPI qui fait foi.

| Votre méthode et le sens réglé | Vous supprimez le rendez-vous | Vous le déplacez |
|---|---|---|
| Outlook ou Google, sens « GLPI → agenda » (réglage par défaut) | GLPI ne lit pas votre agenda : le rendez-vous revient à la prochaine modification de la tâche | Il reste où vous l'avez mis, jusqu'à la prochaine modification de la tâche dans GLPI |
| Outlook ou Google, sens « les deux » | Il est recréé dans les minutes qui suivent | Les nouvelles dates sont reportées sur la tâche GLPI : sa durée peut changer |
| Invitation par e-mail | Il est renvoyé à la prochaine modification de la tâche | Rien ne revient dans GLPI |

Pour annuler une intervention, supprimez ou déplanifiez la **tâche dans GLPI**.

## Ce qui ne crée rien

- une tâche **sans date** ;
- une tâche attribuée à un **groupe** ;
- un ticket qui vous est attribué mais **sans tâche planifiée** ;
- une tâche d'un technicien qui n'est pas dans la liste du plugin.
