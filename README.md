# GLPI Sync Calendar

[![Documentation](https://img.shields.io/badge/documentation-en%20ligne-1f6feb?style=for-the-badge)](https://jcd-glpi-plugins.github.io/glpisynccalendar/) ![GLPI](https://img.shields.io/badge/GLPI-11%20%7C%2012-0e8a16) ![Statut](https://img.shields.io/badge/statut-version%20de%20test-d4a72c) ![Licence](https://img.shields.io/badge/licence-GPL%20v3%2B-6e7781)

> 📖 **Documentation complète : [lire la documentation](https://jcd-glpi-plugins.github.io/glpisynccalendar/)**
>
> Guide utilisateur, guide administrateur pas à pas (Microsoft 365, Google Workspace, invitation) et documentation développeur, avec des captures.

GLPI Sync Calendar (*glpisynccalendar*, anciennement *GLPISync365*) est un plugin pour GLPI qui met les **tâches planifiées** d'un technicien dans son **agenda d'entreprise**, sans qu'il ait rien à faire : une tâche de ticket ou un événement de planning à son nom, avec des dates, devient un rendez-vous. Trois méthodes, utilisables ensemble : écriture directe dans **Outlook** (Microsoft 365), écriture directe dans **Google Agenda** (Google Workspace), ou **invitation par e-mail** sans aucun accès aux agendas.

![La page de réglages du plugin](docs/images/reglages.png)

## Ce que fait le plugin

- **GLPI → agenda** : une tâche planifiée (technicien + dates) crée le rendez-vous ; modification, réattribution et suppression suivent.
- **Agenda → GLPI**, au choix : les rendez-vous de l'agenda professionnel du technicien deviennent des événements de son planning GLPI. Les deux sens peuvent être actifs ensemble.
- **Aucun compte à relier** : GLPI agit au nom d'une application (Microsoft) ou d'un compte de service (Google). Ce qu'elle a le droit de faire se règle chez le fournisseur, et peut être limité à un groupe de techniciens côté Microsoft.
- **Invitation par e-mail** : GLPI envoie une invitation de calendrier par sa propre messagerie, la met à jour si la tâche change et l'annule si elle est supprimée. Rien n'est à préparer chez Microsoft ni chez Google.
- **Une méthode par technicien**, les trois pouvant servir en même temps. Comptes d'entreprise uniquement.
- **Rendez-vous privés** masqués par défaut quand GLPI lit les agendas : un créneau « Privé », sans titre ni contenu.
- **Rien n'est retiré pour cause de chevauchement** : un rendez-vous n'est retiré que si sa tâche est supprimée, n'a plus de dates ou passe à un autre technicien.
- **Lien de signature** : avec le plugin RP, le rendez-vous porte le lien mobile du ticket (rapport, bons de livraison), protégé par la connexion GLPI.
- **File d'attente** : chaque changement est noté puis envoyé par une action automatique, toutes les 5 minutes. Si le service est en panne ou refuse l'accès, les éléments attendent et repartent seuls.
- **Documentation intégrée** à la page de réglages : un onglet par sujet, une recherche, les commandes à copier, et « Voir la solution » après un test en échec.

## Versions

| GLPI | Branche | Version du plugin | Étiquette |
|---|---|---|---|
| 12.0.x | `GLPI_12` | 1.0.0_beta2 | `glpisynccalendar-1.0.0_beta2_glpi12` (préversion) |
| 11.x | `GLPI_11` | 1.0.0_beta2 | `glpisynccalendar-1.0.0_beta2_glpi11` (préversion) |

Prenez la version qui correspond à votre GLPI : une version prévue pour une série de GLPI ne s'installe pas sur une autre.

Le plugin est en **version de test**. Ce qui a été vérifié, et ce qui ne l'est pas encore, est écrit dans [Tests](https://jcd-glpi-plugins.github.io/glpisynccalendar/developpeur/tests.html).

## Prérequis

- GLPI : la série indiquée dans le tableau des versions, avec la version de PHP qu'elle demande ; extensions PHP **curl** et **openssl**.
- Les actions automatiques de GLPI en service (cron du serveur).
- Des techniciens dont l'adresse mail GLPI est celle de leur compte professionnel.
- Pour les invitations : les notifications par courriel de GLPI activées, avec une adresse d'expédition.
- Facultatif : le plugin **RP** pour le lien de signature ; le plugin **OAuthSSO** pour reprendre son application Microsoft.

## Installation

1. Prenez la branche qui correspond à votre GLPI (tableau ci-dessus).
2. Copiez le dossier dans `plugins` : il doit s'appeler `glpisynccalendar`.
3. Dans GLPI, ouvrez **Configuration > Plugins**, cliquez sur **Installer**, puis sur **Activer**.
4. Réglez le plugin dans **Configuration > Générale > GLPI Sync Calendar**.

Pour la mise à jour, le choix de la méthode et la préparation de Microsoft 365 ou de Google Workspace, suivez le [guide administrateur](https://jcd-glpi-plugins.github.io/glpisynccalendar/administrateur/).

## Documentation

- [Guide utilisateur](https://jcd-glpi-plugins.github.io/glpisynccalendar/utilisateur/) : ce qui arrive dans l'agenda, ce qui revient dans GLPI, questions fréquentes
- [Guide administrateur](https://jcd-glpi-plugins.github.io/glpisynccalendar/administrateur/) : installation, réglages, Outlook, limitation à un groupe, Google Agenda, invitation, dépannage
- [Documentation développeur](https://jcd-glpi-plugins.github.io/glpisynccalendar/developpeur/) : architecture, données, tests, différences GLPI 11 / 12
- [Journal des modifications](CHANGELOG.md)

## Licence

Distribué sous licence GNU GPL v3 ou ultérieure. © JCD Groupe — Joris Reinert. Le texte complet est dans le fichier [LICENSE](LICENSE).
