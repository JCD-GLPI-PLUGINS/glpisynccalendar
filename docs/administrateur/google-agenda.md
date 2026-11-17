---
title: "Google Agenda"
parent: Guide administrateur
nav_order: 7
---

# Google Agenda

GLPI écrit dans les agendas Google Workspace au nom d'un compte de service autorisé sur le domaine, sans compte à
relier pour les techniciens. Réservé à Google Workspace : un compte Gmail personnel ne convient pas.

## 1. Ce qu’il faut

- Des comptes **Google Workspace** : un compte Gmail personnel ne peut pas être utilisé.
- Un accès à Google Cloud (console.cloud.google.com) pour créer un compte de service.
- Un super-administrateur Google Workspace (admin.google.com) pour autoriser ce compte de service sur le domaine.

## 2. Activer l’API dans Google Cloud

- Créez ou choisissez un projet.
- API et services → Bibliothèque → « Google Calendar API » → Activer.

## 3. Créer le compte de service

- IAM et administration → Comptes de service → Créer un compte de service.
- Nom libre (par exemple « GLPI Agenda »). Aucun rôle à lui attribuer dans le projet : passez les étapes facultatives.

## 4. Créer la clé JSON

- Ouvrez le compte de service → onglet « Clés » → Ajouter une clé → Créer une clé → JSON. Un fichier est téléchargé : conservez-le en lieu sûr.
- Si la création est refusée : dans une organisation Google Cloud créée depuis mai 2024, elle est bloquée par défaut. Un administrateur des règles d’organisation doit lever la contrainte `iam.disableServiceAccountKeyCreation` pour le projet.

## 5. Autoriser le compte de service sur le domaine

- Dans admin.google.com : Sécurité → Contrôle des accès et des données → Commandes des API → Gérer la délégation au niveau du domaine → Ajouter.
- « ID client » : le numéro affiché dans le bloc Google Agenda de GLPI une fois la clé enregistrée (étape 6), ou le champ `client_id` du fichier JSON. C’est un numéro, pas l’adresse du compte de service.
- « Niveaux d’accès OAuth » : `https://www.googleapis.com/auth/calendar.events`
- Cliquer « Autoriser ». La prise d’effet est souvent immédiate, mais peut demander jusqu’à 24 heures.

## 6. Dans GLPI

- Collez le contenu entier du fichier JSON dans « Clé du compte de service », puis enregistrez. La clé est chiffrée et n’est jamais réaffichée.
- « Tester la connexion » vérifie la clé ; « Tester l’accès » sur un technicien vérifie l’autorisation sur le domaine.

## 7. Correspondance des comptes

- L’adresse mail principale du technicien dans GLPI — ou, à défaut, son identifiant GLPI — doit être l’adresse principale de son compte Google Workspace.

## 8. Limiter l’accès : ce que Google permet

- Contrairement à Microsoft, l’autorisation sur le domaine ne peut pas être limitée à un groupe : elle vaut pour **tous les comptes** du domaine.
- Ce qui la limite, c’est le niveau d’accès : avec `https://www.googleapis.com/auth/calendar.events`, le compte de service ne peut toucher qu’aux événements d’agenda — ni aux mails, ni aux fichiers. N’en ajoutez aucun autre.
- GLPI ne s’en sert que pour les techniciens de la liste du bloc Google Agenda.
- Protégez le fichier JSON : il vaut accès aux agendas. En cas de doute, supprimez la clé dans Google Cloud (compte de service → onglet « Clés ») et créez-en une nouvelle.
- Pour couper tout accès d’un coup : supprimez l’entrée dans « Gérer la délégation au niveau du domaine ».
- Si c’est trop large pour votre organisation : [utilisez l’invitation par e-mail](invitation.md), elle n’accède à aucun agenda.

## 9. Erreurs courantes

### unauthorized_client — délégation refusée

Le compte de service n’est pas autorisé sur le domaine, ou pas pour la bonne portée. Dans la console d’administration, l’entrée doit porter le numéro d’ID client (pas l’adresse du compte de service) et la portée `https://www.googleapis.com/auth/calendar.events` exactement. Après une modification, attendez quelques minutes — jusqu’à 24 heures.

### access_denied ou admin_policy_enforced — bloqué par une règle

Une règle d’administration Google Workspace bloque cette portée ou cette application : un super-administrateur doit l’autoriser (Sécurité → Commandes des API).

### invalid_grant « Invalid email or User ID » — compte introuvable

L’adresse du technicien n’est pas celle d’un compte Google Workspace de ce domaine : corrigez son adresse mail dans GLPI.

### invalid_grant « Invalid JWT Signature » — clé refusée

La clé a été supprimée ou désactivée dans Google Cloud, ou le fichier JSON a été collé incomplet. Créez une nouvelle clé et collez le fichier entier.

### invalid_grant « Token must be a short-lived token » — horloge

L’heure du serveur GLPI est décalée : synchronisez-la (NTP).

### 403 — API non activée ou accès refusé (accessNotConfigured)

L’API Google Calendar n’est pas activée dans le projet du compte de service (étape 2), ou l’agenda du technicien n’est pas accessible.

---

Ce texte est celui de l'onglet « Google Agenda » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
