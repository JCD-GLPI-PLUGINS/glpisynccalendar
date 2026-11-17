---
title: Données
parent: Documentation développeur
nav_order: 2
---

# Données

## Tables

Créées par `plugin_glpisynccalendar_install()` (`hook.php`) si elles sont absentes, jamais recréées : une réinstallation
par-dessus garde les techniciens et les rendez-vous déjà posés.

### `glpi_plugin_glpisynccalendar_users`

Une ligne par technicien synchronisé. **La présence de la ligne vaut autorisation** ; le reste est informatif.

| Colonne | Contenu |
|---|---|
| `users_id` | Le technicien (unique). |
| `provider` | Sa méthode : `microsoft`, `google` ou `invite`. |
| `mailbox` | L'adresse qui a répondu la dernière fois. |
| `last_sync_at` | Dernier envoi réussi. |
| `last_error` | Dernière erreur, vidée au succès suivant. |
| `date_creation` | Ajout à la liste. |

### `glpi_plugin_glpisynccalendar_events`

La table de correspondance : où se trouve le rendez-vous de chaque élément GLPI.

| Colonne | Contenu |
|---|---|
| `itemtype`, `items_id`, `users_id` | L'élément GLPI (`TicketTask`, `PlanningExternalEvent`) et le technicien. Clé unique. |
| `provider`, `mailbox` | Où le rendez-vous a été posé. |
| `event_id` | Son identifiant chez le fournisseur. Pour une invitation : l'`UID`, plus l'objet et les dates du dernier envoi, de quoi l'annuler. |
| `hash` | Empreinte de ce qui a été envoyé : identique, rien n'est renvoyé. |
| `origin` | `out` : créé dans GLPI ; `in` : créé dans l'agenda. |
| `private` | 1 si le rendez-vous est privé et importé sans son contenu. |
| `date_mod` | Dernière écriture. |

### `glpi_plugin_glpisynccalendar_queue`

| Colonne | Contenu |
|---|---|
| `itemtype`, `items_id` | L'élément à mettre en accord avec l'agenda. |
| `action` | `upsert` ou `delete`. |
| `attempts` | Nombre d'essais en erreur. |
| `date_creation` | Entrée dans la file. |
| `next_try_at` | Pas avant cette date. |
| `last_error` | Dernier message. |

### `glpi_plugin_glpisynccalendar_logs`

Le journal affiché sous « Dernières erreurs » : `date_creation`, `users_id`, `level`, `message`. Purgé au-delà de
30 jours à chaque passage de l'action automatique.

## Colonnes ajoutées après coup

La version reste la même tant que le plugin est en test : une colonne ajoutée par une mise à jour des fichiers est créée
à la demande par `Config::isInstalled()`, appelée par la page de réglages et par l'action automatique. Pour un
changement plus lourd, désinstaller puis réinstaller.

## Réglages

Dans `glpi_configs`, contexte `plugin:glpisynccalendar`.

| Clé | Contenu |
|---|---|
| `direction` | `push` (GLPI → agenda, par défaut), `pull` ou `both`. |
| `private_events` | `busy` (par défaut), `skip` ou `full`. |
| `ms_source` | `own` (application dédiée) ou l'application d'OAuthSSO choisie. |
| `tenant_id`, `client_id` | Application dédiée. |
| `client_secret` | Secret de l'application dédiée, **chiffré**. |
| `google_key` | Clé JSON du compte de service, **chiffrée**. |

Le chiffrement est celui de GLPI (`GLPIKey`), déclenché par le crochet `secured_configs` : le contexte doit valoir
`plugin:` suivi de la clé déclarée au crochet. Un secret n'est jamais réaffiché ; un champ laissé vide garde la valeur
enregistrée.

## Action automatique

`ProcessQueue`, portée par `PluginGlpisyncCalendarCronTask`, toutes les 5 minutes, en mode externe (cron du serveur).
Un passage : purge du journal, puis file GLPI → agenda, puis lecture des agendas si ce sens est activé et que le service
répond. Le résumé du passage est écrit dans le journal de l'action automatique.

## Délais et plafonds

Constantes de `PluginGlpisyncCalendarConstants`.

| Constante | Valeur | Rôle |
|---|---|---|
| `QUEUE_BATCH` | 50 | Éléments traités au plus par passage. |
| `QUEUE_TIME_BUDGET` | 40 s | Durée maximale de la file par passage : le cron de GLPI est partagé. |
| `PULL_TIME_BUDGET` | 30 s | Durée maximale de la lecture des agendas par passage. |
| `RETRY_UNAVAILABLE` | 5 min | Nouvel essai quand le service ne répond pas ou que la connexion est à corriger. |
| `RETRY_DENIED` | 15 min | Nouvel essai quand l'accès est refusé. |
| `RETRY_MAX_DELAY` | 1 h | Plafond entre deux essais d'un élément en erreur. |
| `QUEUE_MAX_AGE` | 7 jours | Un élément en erreur depuis plus longtemps est retiré de la file. |
| `PULL_PAST_DAYS`, `PULL_FUTURE_DAYS` | 1, 60 | Période relue dans les agendas. |
| `PULL_GRACE` | 15 min | Un rendez-vous tout juste envoyé n'est pas considéré comme supprimé. |
| `LOG_RETENTION` | 30 jours | Conservation du journal du plugin. |

## Désinstallation

Supprime les quatre tables, les réglages (contexte `plugin:glpisynccalendar`) et l'action automatique. Installation et
désinstallation retirent aussi ce que les versions d'avant le 16/11/2026 ont laissé : tables `glpi_plugin_outlook_*`,
réglages `plugin:glpisync365`, droit `plugin_glpisynccalendar_family`.
