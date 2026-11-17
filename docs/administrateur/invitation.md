---
title: "Invitation par e-mail"
parent: Guide administrateur
nav_order: 8
---

# Invitation par e-mail

La méthode sans aucun accès aux agendas : GLPI envoie une invitation de calendrier par sa propre messagerie. Rien
n'est à préparer chez Microsoft ni chez Google.

## 1. Le principe

- GLPI n’accède à **aucun agenda** : il envoie au technicien, par sa propre messagerie, une invitation de calendrier standard.
- Aucune application, aucun droit à donner chez Microsoft ou Google.
- Fonctionne avec Outlook, Google Agenda et la plupart des agendas.

## 2. Ce que reçoit le technicien

- Un mail d’invitation avec l’objet, les dates, la description et, si le plugin RP est actif, le lien de signature.
- Outlook inscrit l’invitation à l’agenda dès sa réception, en « provisoire ». Google Agenda le fait selon le réglage « Ajouter les invitations à mon agenda » du technicien.
- Tâche modifiée : la **même invitation** est renvoyée, l’agenda met à jour le rendez-vous sans en créer un second.
- Tâche supprimée, déplanifiée ou passée à un autre technicien : une annulation est envoyée.

## 3. Ce qu’il faut dans GLPI

- Configuration → Notifications : les notifications par courriel doivent être activées, et la messagerie d’envoi configurée.
- Une adresse d’expédition. L’adresse « sans réponse » est utilisée si elle existe : aucune réponse n’est demandée au technicien, pour qu’un « Accepté » ne revienne pas dans GLPI sous forme de ticket.
- Une adresse mail sur la fiche GLPI du technicien.

## 4. Les limites

- GLPI ne sait pas si l’invitation a été reçue, acceptée ou classée en indésirable.
- Le sens « Agenda → GLPI » est impossible : rien n’est lu dans l’agenda.
- Si le technicien supprime le rendez-vous de son agenda, il n’est renvoyé qu’à la prochaine modification de la tâche.

## 5. Vérifier

- « Vérifier la messagerie de GLPI » indique l’adresse d’expédition utilisée.
- Dans le suivi, « Envoyer une invitation de test » envoie au technicien une invitation d’un quart d’heure pour le lendemain, à refuser ou supprimer.

## 6. Problèmes courants

### L’envoi de mails est désactivé, ou aucune adresse d’expédition

Activez les notifications par courriel et renseignez l’adresse d’expédition dans Configuration → Notifications.

### « Invitation non envoyée »

Le serveur de messagerie de GLPI a refusé ou n’a pas répondu. L’invitation reste en attente et repart seule ; vérifiez la configuration de la messagerie si cela dure.

### Le mail arrive, mais sans boutons d’invitation ou sans inscription à l’agenda

Vérifiez qu’il n’est pas en indésirable. Dans Google Agenda : Paramètres → Paramètres des événements → « Ajouter les invitations à mon agenda ». Dans Outlook, le traitement automatique des demandes de réunion doit être actif (réglage par défaut).

---

Ce texte est celui de l'onglet « Invitation par e-mail » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
