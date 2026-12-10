---
title: "La page de réglages"
parent: Guide administrateur
nav_order: 3
---

# La page de réglages

Les réglages sont dans **Configuration → Générale → onglet GLPI Sync Calendar** (droit de modifier la configuration
de GLPI). La page ne porte que les réglages : chaque carte de connexion a un bouton d’aide qui ouvre la documentation au bon endroit.

![La page de réglages](../images/reglages.png)

## Les trois parties de la page

| Partie | Contenu |
|---|---|
| **1. Ce qui est synchronisé** | Le sens de synchronisation et le sort des rendez-vous privés. Ces deux réglages concernent les techniciens reliés à Outlook ou à Google Agenda. |
| **2. Comment GLPI atteint l'agenda des techniciens** | Un bloc par méthode (Outlook, Google Agenda, invitation), avec sa connexion, son bouton **Tester la connexion** et sa liste de techniciens. |
| **3. Suivi** | Pour chaque technicien : sa méthode, l'adresse qui répond, son dernier envoi, sa dernière erreur, et deux boutons. |

Le bouton **Sauvegarder**, sous les cartes de connexion, enregistre les parties 1 et 2. Une carte sans technicien n’a pas besoin d’être renseignée.

## 1. Sens de synchronisation

- **GLPI → agenda** : une tâche de ticket ou un événement de planning planifié (avec des dates) apparaît dans l’agenda du technicien. Rien ne revient de l’agenda.
- **Agenda → GLPI** : les rendez-vous de son agenda professionnel (d’hier à 60 jours) apparaissent dans son planning GLPI. GLPI n’écrit rien dans l’agenda.
- **Les deux sens** : un rendez-vous déplacé d’un côté l’est aussi de l’autre ; déplacer dans l’agenda une tâche de ticket change ses dates, et donc sa durée, dans GLPI.
- Ce réglage concerne les techniciens reliés à Outlook ou à Google Agenda. Une invitation par e-mail, elle, ne va que de GLPI vers le technicien.

## 2. Rendez-vous privés

- Concerne les rendez-vous que le technicien a marqués « privé », « personnel » ou « confidentiel » dans son agenda, quand GLPI lit les agendas (sens « Agenda → GLPI » ou « Les deux sens »).
- **Occupé** : le créneau apparaît dans GLPI sous le nom « Privé », sans titre, lieu ni contenu. Il n’est pas modifiable depuis GLPI.
- **Ne pas importer** : rien n’apparaît dans GLPI ; le créneau y semble libre.
- **Tout importer** : titre et contenu visibles dans le planning GLPI.

## 3. Ce qui est retiré d’un agenda, et ce qui ne l’est jamais

- Deux tâches au même moment donnent deux rendez-vous : rien n’est retiré pour cause de chevauchement.
- Un rendez-vous n’est retiré que si sa tâche est supprimée, n’a plus de dates, ou passe à un autre technicien.
- Retirer un technicien d’une liste n’efface rien dans son agenda.
- Outlook et Google Agenda : un rendez-vous ne se supprime que là où il a été créé ; supprimé de l’autre côté, il y revient.

## Les blocs des méthodes

![Les blocs Google Agenda et Invitation par e-mail](../images/methodes.png)

- **Secret client** (Outlook) et **clé du compte de service** (Google) : chiffrés par GLPI, jamais réaffichés. Un champ
  laissé vide garde la valeur enregistrée.
- **Tester la connexion** : vérifie les valeurs **enregistrées**, pas celles en cours de saisie. Enregistrez d'abord.
- **Listes de techniciens** : chaque nom est suivi de son adresse mail, la recherche accepte le nom ou l'adresse.
  Un technicien n'a qu'une méthode : choisi dans plusieurs listes, il n'est gardé que dans la première (Outlook, puis
  Google Agenda, puis invitation), et un message le signale à l'enregistrement.
- Ajouté à une liste, un technicien reçoit aussitôt ses tâches à venir. Passé d'une méthode à une autre, ses
  rendez-vous à venir sont déplacés ; les rendez-vous passés restent dans l'ancien agenda.
- **Invitation par e-mail** : le bloc n'a aucun champ à remplir, il rappelle l'adresse d'expédition de GLPI. Seuls des
  comptes GLPI peuvent être choisis, pas une adresse libre : une tâche se planifie toujours pour un compte GLPI.

## Le suivi

![Le tableau de suivi](../images/suivi.png)

| Colonne ou bouton | Ce qu'il dit |
|---|---|
| **Méthode**, **Adresse** | La méthode du technicien et l'adresse qui a répondu (adresse mail, ou identifiant GLPI pour Outlook). |
| **État** | « Synchronisé », « Erreur », « Adresse mail manquante », ou « Aucune tâche envoyée pour l'instant ». |
| **Dernière synchro**, **Dernière erreur** | Date du dernier envoi réussi ; message de la dernière erreur. |
| **Tester l'accès** | Outlook et Google : l'application atteint-elle l'agenda de ce technicien ? |
| **Envoyer une invitation de test** | Invitation : un rendez-vous d'un quart d'heure pour le lendemain, à supprimer. |
| **Renvoyer les tâches à venir** | Remet en file les tâches à venir du technicien ; elles partent au passage suivant. Une tâche déjà envoyée et inchangée depuis n'est pas renvoyée. |

Au-dessus du tableau : le sens en cours et le nombre d'éléments en attente d'envoi. En dessous : les dernières erreurs
du journal du plugin (gardé 30 jours).

## Un test en échec

![Un test en échec et le bouton Voir la solution](../images/test_en_echec.png)

Le message dit ce que le fournisseur a répondu. **Voir la solution** ouvre la documentation sur le paragraphe qui
explique cette erreur.

## La documentation intégrée

![La fenêtre de documentation](../images/documentation.png)

Le bouton **Documentation**, en haut de la page, ouvre un guide à onglets : démarrage, réglages, Outlook (application
dédiée, application d'OAuthSSO, limitation de l'accès), Google Agenda, invitation. La recherche porte sur tous les
onglets à la fois : un mot, un code d'erreur (`AADSTS7000215`) ou une commande. Chaque onglet indique son nombre
de résultats.

![La recherche dans la documentation](../images/documentation_recherche.png)

---

Ce texte est celui de l'onglet « Réglages » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
