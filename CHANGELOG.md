# Journal des changements

## 1.0.0_beta2 — 2026-12-10

La configuration de la synchronisation, de Microsoft 365, de Google Agenda et des invitations utilise les cartes et les champs natifs de GLPI. Le suivi et les tests restent accessibles depuis la page.

Copier le dossier de la version prévue pour votre GLPI, puis choisir « Mettre à jour » et « Activer » dans **Configuration → Plugins**.

## 1.0.0_beta1 — 2026-11-17

Licence (20/11/2026) : GNU GPL v3 ou ultérieure, la même pour tous les plugins ; texte complet dans `LICENSE`.

Affichage (20/11/2026) : onglets de la documentation intégrée soulignés, comme dans les autres plugins.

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
