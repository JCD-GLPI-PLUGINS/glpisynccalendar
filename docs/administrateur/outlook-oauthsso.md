---
title: "Outlook : application d'OAuthSSO"
parent: Guide administrateur
nav_order: 5
---

# Outlook : application d'OAuthSSO

Si le plugin OAuthSSO est installé, son application Microsoft peut être reprise : aucun identifiant à saisir dans
GLPI. Le plugin OAuthSSO n'est pas nécessaire au fonctionnement de GLPI Sync Calendar.

## 1. Choisir l’application

- **Application dédiée (recommandé)** : séparée du SSO, son secret n’a aucun effet sur la connexion des utilisateurs.
- **Reprendre l’application d’OAuthSSO** : aucune saisie dans GLPI, mais si son secret expire, la connexion SSO ET l’agenda tombent ensemble.

## 2. Retrouver l’application d’OAuthSSO dans Entra (entra.microsoft.com)

- Applications → Inscriptions d’applications → onglet « Toutes les applications ».
- Cherchez l’application par son « ID d’application (client) » : c’est l’ID client de l’application d’OAuthSSO. Dans le plugin, ce tableau liste vos applications ; ci-dessous, un exemple.

| Application d’OAuthSSO | ID client à chercher dans Entra | Tenant ID |
|---|---|---|
| SSO GLPI | `3b9a7c1e-2d4f-4a68-b0c5-6e7f8091a2b3` | `8f1c2d3e-4a5b-4c6d-9e7f-0a1b2c3d4e5f` |

## 3. Ajouter la permission

- API autorisées → Ajouter une autorisation → Microsoft Graph → **Autorisations d’application** (pas « déléguées »).
- Cocher `Calendars.ReadWrite` → Ajouter des autorisations.
- Cliquer « Accorder un consentement d’administrateur pour \<votre organisation\> » : le statut doit passer à une coche verte.
- Rôle requis pour ce consentement : Administrateur général ou Administrateur de rôle privilégié.

Les autorisations déjà présentes sur l’application (connexion des utilisateurs : `openid`, `profile`, `User.Read`…) restent en place : on en AJOUTE une, on n’en retire aucune.

## 4. Secret : rien à créer

- GLPI reprend le secret déjà enregistré dans OAuthSSO.
- Quand ce secret expire, renouvelez-le dans Entra puis dans OAuthSSO : la connexion SSO et l’agenda repartent ensemble.

## 5. Dans GLPI

- Dans « Application Entra », choisissez « Celle d’OAuthSSO : … » puis enregistrez. Aucun autre champ à remplir.
- Dans OAuthSSO, le champ « Tenant ID » de l’application doit contenir l’identifiant de VOTRE organisation (GUID de « ID de l’annuaire (locataire) »), pas `common`.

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

Ce texte est celui de l'onglet « Outlook : OAuthSSO » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
