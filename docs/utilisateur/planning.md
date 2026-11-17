---
title: Vos rendez-vous d'agenda dans GLPI
parent: Guide utilisateur
nav_order: 2
---

# Vos rendez-vous d'agenda dans GLPI

Par défaut, rien ne revient de votre agenda vers GLPI. L'administrateur peut activer le sens **Agenda → GLPI** (ou
**les deux sens**) : vos rendez-vous professionnels apparaissent alors dans votre planning GLPI, et vos collègues voient
quand vous êtes pris.

Ce sens n'existe que pour **Outlook** et **Google Agenda**. Avec l'invitation par e-mail, GLPI ne lit aucun agenda.

## Ce qui est repris

- les rendez-vous de votre agenda professionnel, **d'hier à dans 60 jours**, rendez-vous répétés compris ;
- ils deviennent des **événements de votre planning** GLPI (Assistance → Planning), à votre nom.

| Dans votre agenda | Dans GLPI |
|---|---|
| Vous créez un rendez-vous | Un événement apparaît dans votre planning |
| Vous le modifiez | L'événement est mis à jour |
| Vous le supprimez | L'événement est retiré |

## Si vous modifiez l'événement dans GLPI

En sens « les deux », un rendez-vous venu de votre agenda et modifié dans GLPI est mis à jour dans l'agenda : GLPI n'y
change que **l'objet et les dates**, jamais le contenu (le lien de visioconférence reste en place).

Supprimé dans GLPI, il y revient : un rendez-vous ne se supprime que là où il a été créé. Pour le faire disparaître,
supprimez-le dans votre agenda.

## Vos rendez-vous privés

Ce que vous avez marqué **privé**, **personnel** ou **confidentiel** dans votre agenda est traité à part. C'est
l'administrateur qui choisit, pour tout le monde :

| Réglage | Ce que GLPI montre |
|---|---|
| **Occupé** (par défaut) | Un créneau nommé « Privé », sans titre, lieu ni contenu. Il n'est pas modifiable depuis GLPI. |
| **Ne pas importer** | Rien : le créneau paraît libre dans GLPI. |
| **Tout importer** | Le rendez-vous avec son titre et son contenu. |

Seul votre agenda professionnel est lu. Un agenda personnel n'est jamais relié au plugin.
