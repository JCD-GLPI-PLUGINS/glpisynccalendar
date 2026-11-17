---
title: "Choisir une méthode et démarrer"
parent: Guide administrateur
nav_order: 2
---

# Choisir une méthode et démarrer

Trois façons d'amener une tâche GLPI dans l'agenda d'un technicien. Elles peuvent servir en même temps :
chaque technicien est rattaché à une seule.

## 1. Choisir une méthode

| Méthode | Ce que fait GLPI | Sens possibles | À préparer chez le fournisseur |
|---|---|---|---|
| **Outlook — Microsoft 365** | Écrit directement dans le calendrier du technicien. | Les trois | Une application Entra et une permission. |
| **Google Agenda — Google Workspace** | Écrit directement dans l’agenda du technicien. | Les trois | Un compte de service autorisé sur le domaine. |
| **Invitation par e-mail** | Envoie une invitation ; n’accède à aucun agenda. | GLPI → agenda seulement | Rien : la messagerie de GLPI suffit. |

- Les trois méthodes peuvent servir en même temps ; un technicien n’est rattaché qu’à une seule.
- Une méthode sans technicien n’a pas besoin d’être renseignée.
- Comptes d’entreprise uniquement : pas de compte Outlook.com ni Gmail personnel.

## 2. L’ordre des opérations

1. Préparez le fournisseur en suivant la page de la méthode choisie : [Outlook, application dédiée](outlook-application-dediee.md), [Outlook, application d’OAuthSSO](outlook-oauthsso.md), [Google Agenda](google-agenda.md) ou [invitation par e-mail](invitation.md).
2. Dans GLPI, remplissez le bloc de la méthode, puis « Enregistrer ».
3. Cliquez « Tester la connexion » : le message doit être vert.
4. Ajoutez les techniciens dans la liste du bloc, puis « Enregistrer ».
5. Dans « 3. Suivi », cliquez « Tester l’accès » sur un technicien.
6. Planifiez une tâche de ticket pour ce technicien : elle arrive dans son agenda en quelques minutes, au passage suivant de la tâche automatique.
7. Outlook seulement, conseillé : limitez l’application aux seuls techniciens ([Outlook : limiter l’accès](outlook-limiter-acces.md)).

## 3. Pour chaque technicien

- Son adresse mail principale dans GLPI doit être celle de son compte Microsoft 365 ou Google Workspace.
- Une tâche sans dates, ou attribuée à un groupe, ne crée rien dans l’agenda.
- Le retirer d’une liste n’efface rien dans son agenda.

## 4. En cas d’erreur

- Un test en échec affiche « Voir la solution » : le bouton ouvre la documentation intégrée au plugin sur le paragraphe concerné.
- La recherche de la documentation intégrée accepte un mot, un code d’erreur (`AADSTS7000215`, `unauthorized_client`) ou une commande (`New-ManagementScope`).
- Le tableau « 3. Suivi » garde la dernière erreur de chaque technicien.

---

Ce texte est celui de l'onglet « Démarrage » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
