---
title: Accueil
nav_order: 1
permalink: /
---

# GLPI Sync Calendar

GLPI Sync Calendar (*glpisynccalendar*) est un plugin pour GLPI qui met les **tâches planifiées** d'un technicien dans
son **agenda d'entreprise**, sans qu'il ait rien à faire : une tâche de ticket ou un événement de planning à son nom,
avec des dates, devient un rendez-vous dans Outlook ou Google Agenda, ou lui arrive par invitation. La tâche change,
le rendez-vous suit.

![La page de réglages du plugin](images/reglages.png)

## Par où commencer ?

| Vous êtes… | Lisez | Ce que vous y trouverez |
|---|---|---|
| **Utilisateur** : technicien | [Guide utilisateur](utilisateur/index.md) | Ce qui arrive dans votre agenda, ce qui revient dans GLPI, les questions fréquentes |
| **Administrateur** : vous installez et réglez le plugin | [Guide administrateur](administrateur/index.md) | Installation, choix de la méthode, Microsoft 365, Google Workspace, invitation, dépannage |
| **Développeur** : vous reprenez le code | [Documentation développeur](developpeur/index.md) | Architecture, données, tests, différences GLPI 11 / 12 |

## Le parcours, en une image

```mermaid
flowchart LR
    A["Tâche de ticket ou<br/>événement de planning<br/>(technicien + dates)"] --> B["File d'attente<br/>du plugin"]
    B --> C["Action automatique<br/>toutes les 5 minutes"]
    C --> D["Outlook<br/>(Microsoft 365)"]
    C --> E["Google Agenda<br/>(Google Workspace)"]
    C --> F["Invitation<br/>par e-mail"]
```

Enregistrer une tâche ne fait que la noter dans une file : GLPI ne ralentit pas et n'échoue pas si l'agenda est lent
ou en panne. L'envoi se fait en arrière-plan, et repart seul après une panne.

## Trois méthodes, utilisables ensemble

| Méthode | Ce que fait GLPI | À préparer |
|---|---|---|
| **Outlook — Microsoft 365** | Écrit dans le calendrier du technicien, et peut le lire. | Une application Entra et une permission. |
| **Google Agenda — Google Workspace** | Écrit dans l'agenda du technicien, et peut le lire. | Un compte de service autorisé sur le domaine. |
| **Invitation par e-mail** | Envoie une invitation de calendrier ; n'accède à aucun agenda. | Rien : la messagerie de GLPI suffit. |

Chaque technicien est rattaché à une seule méthode. Les comptes sont des comptes d'entreprise : pas de compte
personnel (Outlook.com, Gmail, iCloud).

## Versions

| GLPI | Version du plugin | Branche |
|---|---|---|
| GLPI 11.x | 1.0.0_beta1 | `GLPI_11` |
| GLPI 12.0.x | 1.0.0_beta1 | `GLPI_12` |

Les écrans sont les mêmes dans les deux versions. Le plugin est en **version de test** : voir ce qui a été vérifié et
ce qui ne l'est pas encore dans [Tests](developpeur/tests.md).

Les captures de cette documentation sont des rendus de la page avec les styles de GLPI (hors d'une instance, ou
dans le GLPI de test pour la fenêtre de documentation) : **toutes les données sont fictives** (personnes, adresses,
identifiants).
