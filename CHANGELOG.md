# Journal des changements

## 1.0.0_beta2 — 2026-12-10

La configuration de la synchronisation, de Microsoft 365, de Google Agenda et des invitations utilise les cartes et les champs natifs de GLPI. Le suivi et les tests restent accessibles depuis la page.

Copier le dossier de la version prévue pour votre GLPI, puis choisir « Mettre à jour » et « Activer » dans **Configuration → Plugins**.

## 1.0.0_beta1 pour GLPI 12 — 2026-11-17

Licence (20/11/2026) : GNU GPL v3 ou ultérieure, la même pour tous les plugins ; texte complet dans `LICENSE`.

Affichage (20/11/2026) : onglets de la documentation intégrée soulignés, comme dans les autres plugins.

**Numéro commun avec GLPI 11** (20/11/2026) : publiée le 19/11 sous le numéro 1.1.0_beta1, cette version prend le numéro de la version pour GLPI 11. Seule l'étiquette dit la série : `glpisynccalendar-1.0.0_beta1_glpi11` et `glpisynccalendar-1.0.0_beta1_glpi12`. Sur un GLPI 12 où la 1.1.0_beta1 est installée : remplacer le dossier, puis « Mettre à jour » (aucun changement de base).

Version de test, pour **GLPI 12**. Mêmes fonctions, mêmes tables et mêmes réglages que la 1.0.0_beta1 pour GLPI 11.

Après la mise à jour de GLPI 11 vers GLPI 12 : remplacer le dossier du plugin, puis cliquer « Mettre à jour » dans
Configuration → Plugins. Aucune migration de base.

- **Plus de jeton CSRF** : GLPI 12 contrôle l'origine des requêtes (`Sec-Fetch-Site`, `Origin`). Le champ
  `_glpi_csrf_token` du formulaire, l'en-tête `X-Glpi-Csrf-Token` des appels de la page et le crochet
  `csrf_compliant` sont retirés ; `Session::getNewCSRFToken()`, dépréciée, n'est plus appelée.
- Plus d'`include` de `inc/includes.php` dans `front/` et `ajax/` (fichier obsolète en GLPI 12).
- GLPI 12.0.0 à 12.0.99, PHP 8.3 au minimum.
- Contrôlé contre le code de GLPI 12.0.0 : les 18 classes se chargent, aucun appel absent ni déprécié
  (`tests/glpi_classes.php`, `tests/glpi_appels.php`). Installée et essayée le 19/11/2026 sur un GLPI 12 réel :
  installation, activation, page de réglages, enregistrement et boutons de test, sans erreur.

## 1.0.0_beta1 pour GLPI 11 — 2026-11-17

Version de test, pour GLPI 11. Le plugin, un temps arrêté, est de nouveau maintenu : il a été réécrit.

**Depuis une version antérieure au 16/11/2026 : désinstaller le plugin puis le réinstaller.** Ses tables ont changé ;
les anciennes sont retirées.

- **Plus aucun compte à relier** : GLPI agit au nom d'une application Entra (Microsoft 365) ou d'un compte de service
  (Google Workspace). L'onglet des préférences et les réglages par technicien disparaissent. Comptes d'entreprise
  seulement.
- **Trois méthodes**, utilisables ensemble, une par technicien : Outlook, Google Agenda, invitation par e-mail
  (iCalendar envoyé par la messagerie de GLPI, sans aucun accès aux agendas).
- **Outlook** : application dédiée au plugin ou application d'OAuthSSO, au choix. L'accès peut être limité à un groupe
  de techniciens dans Exchange Online ; un technicien hors du groupe reste en attente et repart seul.
- **Sens de synchronisation réglable** : GLPI → agenda (par défaut), agenda → GLPI, ou les deux. Un rendez-vous ne se
  supprime que là où il a été créé.
- **Rendez-vous privés** : créneau « Privé » sans contenu (par défaut), non importé, ou importé en entier.
- **Suppression** : jamais pour cause de chevauchement ; seulement si la tâche est supprimée, n'a plus de dates ou
  passe à un autre technicien. Sortir un technicien des listes n'efface rien.
- **File d'attente** : l'enregistrement d'une tâche ne fait que la noter ; l'action automatique `ProcessQueue` envoie,
  toutes les 5 minutes. Service en panne, connexion à corriger ou accès refusé : attente sans limite, reprise seule.
- **Lien de signature** du plugin RP dans le rendez-vous, s'il est installé ; sinon le lien du ticket.
- **Page de réglages** en trois parties (ce qui est synchronisé, un bloc par méthode, suivi), avec une icône d'onglet.
  Les listes de techniciens affichent l'adresse mail à côté du nom.
- **Documentation intégrée** : une fenêtre à onglets avec recherche, commandes à copier, et « Voir la solution » après
  un test en échec.
- Secret Microsoft et clé Google chiffrés par GLPI, jamais réaffichés.
- Refus d'accès par `AccessDeniedHttpException` : `Html::displayRightError()` est dépréciée en GLPI 11.
- **Documentation** : dossier `docs/` (guides utilisateur, administrateur et développeur). Le lien du plugin
  (Configuration → Plugins) y mène.
- **Tests** : dossier `tests/` (banc d'essai hors GLPI, contrôles contre le code de GLPI).
- Retrait de `sql/empty-1.0.0.sql`, qui décrivait les tables des anciennes versions.

Limites connues de cette version de test : les échanges réels avec Microsoft Graph et Google Workspace restent à
vérifier (voir `docs/developpeur/tests.md`).
