---
title: Questions fréquentes
parent: Guide utilisateur
nav_order: 3
---

# Questions fréquentes

## Ma tâche n'apparaît pas dans mon agenda

Vérifiez, dans l'ordre :

1. la tâche a une **date de début** et une durée ;
2. vous en êtes le **technicien** (pas un groupe) ;
3. vous avez attendu **5 minutes** ;
4. votre **adresse mail** dans GLPI (Mes préférences) est celle de votre compte professionnel Microsoft ou Google.

Si tout est bon, prévenez l'administrateur : il voit dans le suivi du plugin si vous êtes dans la liste et la dernière
erreur renvoyée pour votre agenda.

## J'ai deux rendez-vous au même moment

C'est voulu : deux tâches planifiées au même moment donnent deux rendez-vous. Le plugin ne retire jamais un rendez-vous
parce qu'il en chevauche un autre.

## J'ai supprimé le rendez-vous par erreur

Modifiez la tâche dans GLPI (un mot dans la description suffit) : le rendez-vous est renvoyé. Tant que la tâche ne
change pas, GLPI considère le rendez-vous comme à jour et ne le renvoie pas.

Si l'administrateur a réglé le sens « les deux », vous n'avez rien à faire : le rendez-vous revient de lui-même dans
les minutes qui suivent.

## Le lien de signature me demande de me connecter

C'est normal : la page du rapport et des bons de livraison est protégée par la connexion GLPI, comme le ticket.

## J'ai reçu l'invitation mais elle n'est pas dans mon agenda

- Regardez dans les indésirables.
- Google Agenda : Paramètres → Paramètres des événements → « Ajouter les invitations à mon agenda ».
- Outlook : le traitement automatique des demandes de réunion doit être actif (c'est le réglage par défaut).

## J'ai refusé l'invitation : la tâche est-elle annulée ?

Non. GLPI ne reçoit aucune réponse : la tâche reste planifiée à votre nom. Pour annuler ou déplacer l'intervention,
faites-le dans GLPI, ou prévenez la personne qui l'a planifiée.

## Puis-je utiliser mon agenda personnel ?

Non. Le plugin ne travaille qu'avec des comptes d'entreprise (Microsoft 365, Google Workspace), ou avec votre adresse
mail professionnelle pour les invitations.

## Mes rendez-vous privés sont-ils visibles dans GLPI ?

Seulement si l'administrateur a activé la lecture des agendas, et par défaut sous la forme d'un créneau « Privé » sans
titre ni contenu. Voir [Vos rendez-vous d'agenda dans GLPI](planning.md).

## Je ne suis plus dans la liste des techniciens : mes rendez-vous sont-ils effacés ?

Non. Sortir de la liste arrête les nouveaux envois, mais n'efface rien dans votre agenda.
