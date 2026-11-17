---
title: Architecture
parent: Documentation développeur
nav_order: 1
---

# Architecture

## Les fichiers

| Fichier | Rôle |
|---|---|
| `setup.php` | Version, bornes GLPI, crochets (`plugin_init_glpisynccalendar`), prérequis (`curl`, `openssl`). |
| `hook.php` | Installation (tables créées si absentes, action automatique), désinstallation, retrait des restes des anciennes versions. |
| `inc/bootstrap.php` | Charge les classes, dans l'ordre. |
| `inc/Constants.php` | Noms des tables, méthodes, sens, délais. |
| `inc/Config.php` | `PluginGlpisyncCalendarConfig` : réglages, onglet de la configuration générale, page de réglages, choix du connecteur (`getClient`). |
| `inc/Help.php` | La documentation intégrée : textes, fenêtre à onglets, recherche, correspondance entre une erreur et son paragraphe (`itemForError`). |
| `front/config.form.php` | Enregistrement du formulaire de réglages. |
| `ajax/action.php` | Boutons de la page, en JSON : `test_connection`, `test_access`, `force_sync`. |
| `inc/HookHandler.php` | Crochets GLPI : note chaque changement dans la file, sans appeler l'agenda. |
| `inc/QueueRepository.php` | La file d'attente. |
| `inc/QueueProcessor.php` | `PluginGlpisyncCalendarQueueProcessor` (dépile la file) et `PluginGlpisyncCalendarCronTask` (action automatique `ProcessQueue`). |
| `inc/SyncService.php` | Sens GLPI → agenda : construit le rendez-vous, le crée, le met à jour ou le retire. |
| `inc/PullService.php` | Sens agenda → GLPI : relit les agendas et compare. |
| `inc/EventData.php` | Forme commune d'un rendez-vous, dates en UTC, empreinte. |
| `inc/EventMap.php` | Table de correspondance entre un élément GLPI et son rendez-vous. |
| `inc/UserState.php` | Techniciens synchronisés, leur méthode, l'adresse qui répond. |
| `inc/CalendarClient.php` | Interface commune des trois connecteurs. |
| `inc/GraphClient.php` | Outlook, par Microsoft Graph, avec un jeton d'application. |
| `inc/GoogleClient.php` | Google Agenda, avec un compte de service et la délégation au niveau du domaine. |
| `inc/InviteClient.php` | Invitation iCalendar envoyée par la messagerie de GLPI. |
| `inc/Http.php` | Appels HTTP (`curl`) et `PluginGlpisyncCalendarApiException`. |
| `inc/Logger.php` | Journal du plugin. |
| `tests/` | Banc d'essai et contrôles contre le code de GLPI. |

## Crochets GLPI

| Crochet | Effet |
|---|---|
| `item_add`, `item_update` sur `TicketTask` et `PlanningExternalEvent` | `HookHandler::onChange` : une ligne dans la file. |
| `item_delete`, `item_purge` sur les mêmes | `HookHandler::onDelete` : une ligne dans la file. |
| `config_page` | Lien *Configurer* de la liste des plugins, vers l'onglet du plugin. |
| `secured_configs` | Fait chiffrer par GLPI le secret Microsoft et la clé Google. |
| `registerClass` (`addtabon` : `Config`) | L'onglet **GLPI Sync Calendar** de la configuration générale. |
| `csrf_compliant` | Branche `GLPI_11` seulement. |

## Le trajet d'une tâche

```mermaid
sequenceDiagram
    participant U as Utilisateur
    participant G as GLPI (TicketTask)
    participant H as HookHandler
    participant F as File d'attente
    participant C as Action automatique<br/>ProcessQueue
    participant S as SyncService
    participant A as Connecteur<br/>(Graph, Google, invitation)
    U->>G: planifie une tâche
    G->>H: item_add / item_update
    H->>F: une ligne (upsert)
    Note over G,F: l'enregistrement de la tâche s'arrête là
    C->>F: éléments dus (50 au plus, 40 s au plus)
    C->>S: processQueueItem
    S->>S: technicien synchronisé ? dates ?<br/>empreinte changée ?
    S->>A: createEvent / updateEvent / deleteEvent
    A-->>S: identifiant du rendez-vous
    S->>S: table de correspondance
    C->>C: puis lecture des agendas,<br/>si ce sens est activé
```

Aucun appel à l'agenda n'a lieu pendant l'enregistrement de la tâche : il ne doit ni ralentir ni échouer parce qu'un
fournisseur est lent ou en panne.

## Les règles du sens GLPI → agenda

- Un rendez-vous par élément GLPI **et** par technicien (clé de la table de correspondance).
- Rien n'est envoyé si l'empreinte (objet, texte, dates) n'a pas changé depuis le dernier envoi.
- Rien n'est retiré pour cause de chevauchement. Un rendez-vous n'est retiré que si l'élément est supprimé, n'a plus
  de dates, ou passe à un autre technicien : c'est la table de correspondance qui dit où le retirer.
- Un technicien sorti des listes : rien n'est effacé dans son agenda.
- Mise à jour d'un rendez-vous disparu de l'agenda (`event_gone`) : il est recréé.

## Les règles du sens agenda → GLPI

- L'agenda de chaque technicien est relu en entier sur la période (d'hier à dans 60 jours), sans jeton de changement :
  aucun état à garder d'un passage à l'autre.
- La colonne `origin` de la table de correspondance dit où le rendez-vous a été créé : `out` (dans GLPI) ou `in` (dans
  l'agenda). **Un rendez-vous ne se supprime que là où il a été créé.**
- Un élément GLPI qui attend dans la file n'est pas touché par la lecture : la modification faite dans GLPI passe
  d'abord.
- Un rendez-vous envoyé depuis moins de 15 minutes et absent de l'agenda n'est pas considéré comme supprimé :
  l'agenda peut tarder à le lister.
- Rendez-vous privés : selon le réglage, créneau « Privé » sans contenu, non importé, ou importé en entier.

## Les connecteurs

Les trois implémentent `PluginGlpisyncCalendarCalendarClient` : `createEvent`, `updateEvent`, `deleteEvent`,
`listEvents`, `updateEventFields`, `testConnection`, `testAccess`.

| Connecteur | Identification | Particularités |
|---|---|---|
| `GraphClient` | Jeton d'application (*client credentials*), application dédiée ou celle d'OAuthSSO | Pas de `/me` : chaque appel désigne la boîte. Microsoft ne garantit que l'UPN : `UserState::tryMailboxes` essaie l'adresse mail puis l'identifiant GLPI et retient celle qui répond. Identifiants par défaut de Graph, pas les immuables : un rendez-vous supprimé répond 404. |
| `GoogleClient` | Compte de service, jeton signé au nom du technicien (`sub`), portée `calendar.events` | Réservé à Google Workspace. |
| `InviteClient` | Aucune : messagerie de GLPI (`GLPIMailer`) | `METHOD:REQUEST` puis le même `UID` avec un `SEQUENCE` plus grand, `METHOD:CANCEL` à la suppression. `RSVP=FALSE` : aucune réponse demandée. `listEvents` ne lit rien : pas de sens agenda → GLPI. |

## Les natures d'erreur

Un échec est une `PluginGlpisyncCalendarApiException`, classée par nature et non par code HTTP (qui n'a pas le même
sens chez Microsoft et chez Google). C'est la nature qui décide du sort de l'élément (`SyncService::failure`).

| Nature | Sens | Sort de l'élément |
|---|---|---|
| `unreachable` | Service injoignable, en panne, ou qui demande de ralentir | En attente, nouvel essai dans 5 minutes, sans limite. Le passage s'arrête là. |
| `config` | Connexion non renseignée ou identifiants refusés | En attente, nouvel essai dans 5 minutes, sans limite. |
| `denied` | Le fournisseur refuse l'accès à l'agenda | En attente, nouvel essai dans 15 minutes, sans limite. Erreur notée sur le technicien. |
| `mailbox_not_found` | Aucune boîte pour cette adresse | Adresse suivante ; sinon erreur. |
| `event_gone` | Le rendez-vous n'existe plus | Recréé (mise à jour) ou considéré comme retiré (suppression). |
| `rejected` | Refus propre à cet élément | Erreur : nouveaux essais espacés (5, 10, 20, 40 minutes, puis une heure), retrait au bout de 7 jours. |

## Dates

Les dates de GLPI sont lues dans le fuseau courant de PHP et envoyées en UTC (`EventData::periodToUtc`). Un élément
dont la fin n'est pas après le début reçoit une durée de 30 minutes.
