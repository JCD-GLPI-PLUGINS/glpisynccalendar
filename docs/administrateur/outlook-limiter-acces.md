---
title: "Outlook : limiter l'accès à un groupe"
parent: Guide administrateur
nav_order: 6
---

# Outlook : limiter l'accès à un groupe

Par défaut, l'application Microsoft peut atteindre le calendrier de toutes les boîtes de l'organisation. Cette page
la limite aux seuls techniciens, par un groupe Exchange. Rien ne change dans GLPI.

Dans la documentation intégrée au plugin, les commandes sont préremplies avec l'ID client de votre application ;
ici, remplacez `<ID d’application>`.

![Les commandes à copier, dans la documentation intégrée](../images/limiter_acces.png)

## 1. À quoi ça sert

- Par défaut, la permission `Calendars.ReadWrite` donne à l’application l’accès aux calendriers de **toutes les boîtes** de l’organisation.
- GLPI ne s’en sert que pour les techniciens de sa liste. Mais si le secret de l’application fuyait, il ouvrirait tous les calendriers : la limite se pose donc chez Microsoft.
- Une fois la limite en place, l’application n’atteint plus que les membres d’un groupe.
- Elle se règle dans **Exchange Online**, en PowerShell : ni dans Entra, ni dans GLPI.

## 2. Deux façons de faire

|   | Rôle Exchange (recommandé) | Règle d’accès d’application |
|---|---|---|
| Nom chez Microsoft | RBAC for Applications | Application Access Policy |
| Statut | Méthode actuelle. | Ancienne méthode : Microsoft l’a remplacée par le rôle Exchange. Elle fonctionne encore. |
| Permission `Calendars.ReadWrite` dans Entra | **À retirer**, une fois le rôle en place. | **À garder**, avec son consentement. |
| « Tester la connexion » dans GLPI | Signale la permission absente : c’est normal. | Vert. |
| Mise en place | Paragraphe 5. | Paragraphe 6. |

**Attention.** N’utilisez qu’une des deux façons pour une même application : cumulées, leurs autorisations s’additionnent.

## 3. Créer le groupe des techniciens

- Centre d’administration Exchange (admin.exchange.microsoft.com) → Destinataires → Groupes → onglet « Sécurité à extension de messagerie » → Ajouter un groupe.
- Nom, par exemple `GLPI-Agenda` ; adresse, par exemple `glpi-agenda@votredomaine.fr`.
- Ajoutez les techniciens comme **membres directs** : les membres d’un sous-groupe ne sont pas pris en compte.
- Types acceptés : groupe de sécurité à extension de messagerie, groupe Microsoft 365, liste de distribution. Un groupe de sécurité simple créé dans Entra, sans adresse, ne convient pas : Exchange ne le voit pas.
- Mettez-y les mêmes personnes que dans la liste des techniciens du bloc Outlook de GLPI.

## 4. Ouvrir PowerShell pour Exchange Online

- Compte à utiliser : un administrateur Exchange, membre du groupe de rôles « Organization Management ».
- Installer le module, une seule fois par poste :

  ```powershell
  Install-Module ExchangeOnlineManagement -Scope CurrentUser
  ```

- Se connecter :

  ```powershell
  Connect-ExchangeOnline -UserPrincipalName admin@votredomaine.fr
  ```

- Les commandes des paragraphes suivants se tapent dans cette fenêtre PowerShell.

## 5. Façon recommandée : le rôle Exchange

1. **Relever les deux identifiants.** Entra → Applications d’entreprise → ouvrir l’application → Vue d’ensemble : notez « ID d’application » et « ID d’objet ». L’« ID d’objet » de la page « Inscriptions d’applications » est différent : ne le prenez pas.
2. **Déclarer l’application dans Exchange.**

   ```powershell
   New-ServicePrincipal -AppId "<ID d’application>" -ObjectId "<ID d’objet>" -DisplayName "GLPI Calendrier"
   ```

3. **Créer le périmètre.** Il désigne les membres du groupe ; remplacez `GLPI-Agenda` par le nom de votre groupe.

   ```powershell
   $dn = (Get-Group -Identity "GLPI-Agenda").DistinguishedName
   New-ManagementScope -Name "GLPI Agenda" -RecipientRestrictionFilter "MemberOfGroup -eq '$dn'"
   ```

4. **Donner le rôle à l’application, sur ce périmètre.**

   ```powershell
   New-ManagementRoleAssignment -App "<ID d’objet>" -Role "Application Calendars.ReadWrite" -CustomResourceScope "GLPI Agenda"
   ```

5. **Vérifier côté Exchange.** La colonne `InScope` doit indiquer `True` pour un technicien du groupe et `False` pour une autre boîte. Ce test répond tout de suite.

   ```powershell
   Test-ServicePrincipalAuthorization -Identity "<ID d’objet>" -Resource "technicien@votredomaine.fr" | Format-Table
   ```

6. **En dernier, retirer la permission dans Entra.** Entra → Inscriptions d’applications → l’application → API autorisées → ligne `Calendars.ReadWrite` → « … » → « Révoquer le consentement d’administrateur », puis « Supprimer l’autorisation ». Tant qu’elle reste, elle s’ajoute au rôle Exchange et l’application garde l’accès à toutes les boîtes. Ne retirez que celle-là : les autres servent à la connexion des utilisateurs.

## 6. Autre façon : la règle d’accès d’application

- La permission `Calendars.ReadWrite` reste dans Entra, avec son consentement.
- Une seule commande ; `glpi-agenda@votredomaine.fr` est l’adresse du groupe.

  ```powershell
  New-ApplicationAccessPolicy -AppId "<ID d’application>" -PolicyScopeGroupId "glpi-agenda@votredomaine.fr" -AccessRight RestrictAccess -Description "GLPI : agendas des techniciens"
  ```

- Vérifier : `AccessCheckResult` doit indiquer `Granted` (« Accordé ») pour un technicien du groupe et `Denied` (« Refusé ») pour une autre boîte.

  ```powershell
  Test-ApplicationAccessPolicy -Identity "technicien@votredomaine.fr" -AppId "<ID d’application>"
  ```

- À réserver à une organisation qui utilise déjà ces règles : pour une nouvelle mise en place, préférez le rôle Exchange.

## 7. Vérifier dans GLPI

- Attendez : un changement met de **30 minutes à 2 heures** à s’appliquer aux appels de GLPI. Les commandes de test d’Exchange, elles, répondent tout de suite.
- Dans « 3. Suivi », cliquez « Tester l’accès » sur un technicien du groupe : la réponse doit être « Accès au calendrier Outlook … : OK ».
- Avec le rôle Exchange, « Tester la connexion » signale que la permission est absente : c’est normal, et c’est la preuve qu’elle est bien retirée d’Entra. Seul « Tester l’accès » compte.
- Technicien dans la liste de GLPI mais hors du groupe : « accès refusé » dans le suivi. Ses tâches restent en attente et repartent seules une fois qu’il est dans le groupe.

## 8. Au quotidien

- Nouveau technicien : ajoutez-le au groupe Exchange ET à la liste des techniciens du bloc Outlook.
- Départ d’un technicien : retirez-le des deux. Rien n’est effacé dans son agenda.
- Voir ce qui est en place :

  ```powershell
  Get-ManagementRoleAssignment -Role "Application Calendars.ReadWrite"
  Get-ManagementScope
  Get-ApplicationAccessPolicy
  ```

## 9. Problèmes courants

### « Accès refusé » pour un technicien pourtant dans le groupe

Le changement n’est pas encore appliqué : comptez jusqu’à 2 heures. Vérifiez aussi qu’il est membre direct du groupe (pas par un sous-groupe), puis relancez la commande de test d’Exchange avec son adresse.

### L’application atteint encore des boîtes hors du groupe

Avec le rôle Exchange : la permission `Calendars.ReadWrite` est encore accordée dans Entra et s’ajoute au rôle. Révoquez son consentement et supprimez-la ; « Tester la connexion » doit ensuite signaler qu’elle est absente.

### « Tester la connexion » indique que la permission manque

C’est normal avec le rôle Exchange : Entra ne connaît pas les droits donnés dans Exchange. Utilisez « Tester l’accès » sur un technicien.

### New-ServicePrincipal refuse l’identifiant

L’« ID d’objet » vient de la page « Inscriptions d’applications ». Prenez celui de la page « Applications d’entreprise ».

### Le groupe est introuvable ou refusé

C’est un groupe de sécurité simple, sans adresse, créé dans Entra : Exchange ne le voit pas. Créez un groupe de sécurité à extension de messagerie.

### Une commande est refusée faute de droits

Le compte connecté à PowerShell doit être membre du groupe de rôles « Organization Management » d’Exchange Online.

---

Ce texte est celui de l'onglet « Outlook : limiter l’accès » de la documentation intégrée au plugin : bouton **Documentation** de la page
de réglages. Sa recherche couvre tous les onglets, et les commandes s'y copient d'un clic.
