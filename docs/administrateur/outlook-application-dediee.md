---
title: "Outlook : application dédiée"
parent: Guide administrateur
nav_order: 4
---

# Outlook : application dédiée

GLPI écrit dans les calendriers Outlook au nom d'une application Entra, sans compte à relier pour les techniciens.
Cette page crée une application réservée au plugin : c'est le choix recommandé.

## 1. Choisir l’application

- **Application dédiée (recommandé)** : séparée du SSO, son secret n’a aucun effet sur la connexion des utilisateurs.
- **Reprendre l’application d’OAuthSSO** : aucune saisie dans GLPI, mais si son secret expire, la connexion SSO ET l’agenda tombent ensemble.

## 2. Créer l’application dans Entra (entra.microsoft.com)

- Applications → Inscriptions d’applications → Nouvelle inscription (menu « Identité » ou « Entra ID » selon la version du portail).
- Nom libre (par exemple « GLPI Calendrier »), type de compte « Locataire unique », URI de redirection : laisser vide.

## 3. Ajouter la permission

- API autorisées → Ajouter une autorisation → Microsoft Graph → **Autorisations d’application** (pas « déléguées »).
- Cocher `Calendars.ReadWrite` → Ajouter des autorisations.
- Cliquer « Accorder un consentement d’administrateur pour \<votre organisation\> » : le statut doit passer à une coche verte.
- Rôle requis pour ce consentement : Administrateur général ou Administrateur de rôle privilégié.

## 4. Créer le secret

- Certificats & secrets → Nouveau secret client.
- Copier la colonne **Valeur** (environ 40 caractères), pas l’« ID du secret » (format GUID). La valeur n’est plus visible ensuite.
- Noter la date d’expiration : à l’expiration, la synchronisation s’arrête jusqu’à la saisie d’un nouveau secret.

## 5. Champs à remplir dans GLPI

| Champ dans GLPI | Où le trouver dans Entra | Format |
|---|---|---|
| Identifiant de l’application (Client ID) | Vue d’ensemble → « ID d’application (client) » | GUID |
| Identifiant du locataire (Tenant ID) | Vue d’ensemble → « ID de l’annuaire (locataire) » | GUID |
| Secret client | Certificats & secrets → colonne « Valeur » | Chaîne d’environ 40 caractères |

## 6. Correspondance des comptes

- L’adresse mail principale du technicien dans GLPI — ou, à défaut, son identifiant GLPI — doit être identique à son identifiant de connexion Microsoft (UPN) : Entra → Utilisateurs → « Nom d’utilisateur principal ».
- Le plugin essaie l’adresse mail, puis l’identifiant, et retient celle des deux qui répond.
- La boîte doit avoir une licence Exchange Online.

## 7. Limiter l’accès aux techniciens (conseillé)

- Par défaut, l’application accède aux calendriers de **toutes les boîtes** de l’organisation.
- Un groupe Exchange permet de la limiter aux seuls techniciens : [voir « Outlook : limiter l’accès »](outlook-limiter-acces.md).

## 8. Erreurs courantes

### AADSTS7000222 — secret expiré

Le secret client a expiré, ou GLPI utilise l’application d’OAuthSSO au lieu de l’application dédiée. Vérifiez l’ID client indiqué dans le message du test, puis créez un nouveau secret et enregistrez sa valeur.

### AADSTS7000215 — secret invalide

L’ID du secret a été collé à la place de sa valeur, ou la valeur est incomplète. Créez un nouveau secret et copiez la colonne « Valeur ».

### AADSTS700016 ou AADSTS90002 — application ou locataire introuvable

L’ID client est incorrect, ou le Tenant ID n’est pas celui de l’organisation où l’application est inscrite.

### 403 — accès refusé (ErrorAccessDenied, Authorization_RequestDenied)

La permission a été ajoutée mais le consentement administrateur n’a pas été accordé, ou elle est de type « déléguée » au lieu d’« application ». Si l’accès est limité à un groupe, le technicien n’en est peut-être pas membre : [voir « Outlook : limiter l’accès »](outlook-limiter-acces.md).

### 404 — boîte introuvable (ErrorInvalidUser, MailboxNotEnabledForRESTAPI)

Ni l’adresse mail GLPI du technicien ni son identifiant ne correspondent à son identifiant de connexion Microsoft (UPN), ou l’utilisateur n’a pas de licence Exchange Online.

---

Ce texte est celui de l'onglet « Outlook : application dédiée » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
