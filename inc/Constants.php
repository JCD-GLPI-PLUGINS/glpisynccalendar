<?php

class PluginGlpisyncCalendarConstants
{
    /**
     * Contexte des réglages dans glpi_configs. Il doit valoir « plugin:<clé> »
     * avec la clé déclarée au hook `secured_configs` (setup.php) : c'est ce qui
     * fait chiffrer les secrets par GLPI, avec sa propre clé.
     */
    public const CONFIG_KEY     = 'glpisynccalendar';
    public const CONFIG_CONTEXT = 'plugin:' . self::CONFIG_KEY;

    /** Réglages chiffrés par GLPI (GLPIKey). */
    public const SECURED_CONFIGS = ['client_secret', 'google_key'];

    // Méthodes pour atteindre l'agenda d'un technicien.
    public const PROVIDER_MICROSOFT = 'microsoft';   // écriture directe dans Outlook
    public const PROVIDER_GOOGLE    = 'google';      // écriture directe dans Google Agenda
    public const PROVIDER_INVITE    = 'invite';      // invitation par e-mail, sans accès à l'agenda

    // Rendez-vous marqués « privé » dans l'agenda, à l'import dans GLPI.
    public const PRIVATE_BUSY = 'busy';   // créneau visible, contenu masqué (par défaut)
    public const PRIVATE_SKIP = 'skip';   // non importé
    public const PRIVATE_FULL = 'full';   // importé avec son contenu

    /** Nom, dans GLPI, d'un rendez-vous privé dont le contenu est masqué. */
    public const PRIVATE_SUBJECT = 'Privé';

    // Sens de synchronisation.
    public const DIRECTION_PUSH = 'push';   // GLPI -> agenda (par défaut)
    public const DIRECTION_PULL = 'pull';   // agenda -> GLPI
    public const DIRECTION_BOTH = 'both';

    /** Début de l'objet de tout rendez-vous envoyé par GLPI. */
    public const SUBJECT_PREFIX = '[GLPI] ';

    /** Techniciens synchronisés, avec leur dernier envoi et leur dernière erreur. */
    public const TABLE_USERS  = 'glpi_plugin_glpisynccalendar_users';

    /** Où se trouve le rendez-vous de chaque élément GLPI. */
    public const TABLE_EVENTS = 'glpi_plugin_glpisynccalendar_events';

    public const TABLE_QUEUE  = 'glpi_plugin_glpisynccalendar_queue';
    public const TABLE_LOGS   = 'glpi_plugin_glpisynccalendar_logs';

    /** Restes des versions précédentes, retirés à l'installation et à la désinstallation. */
    public const LEGACY_TABLES = [
        'glpi_plugin_outlook_link',
        'glpi_plugin_outlook_event_map',
        'glpi_plugin_outlook_queue',
        'glpi_plugin_outlook_logs',
        'glpi_plugin_outlook_user_policy',
    ];
    public const LEGACY_CONFIG_CONTEXT = 'plugin:glpisync365';
    public const LEGACY_RIGHT          = 'plugin_glpisynccalendar_family';

    // État d'un technicien, pour l'affichage.
    public const STATUS_OK         = 'ok';
    public const STATUS_ERROR      = 'error';
    public const STATUS_WAITING    = 'waiting';
    public const STATUS_NO_MAILBOX = 'no_mailbox';

    public const ACTION_UPSERT = 'upsert';
    public const ACTION_DELETE = 'delete';

    public const RESULT_SUCCESS  = 'success';
    public const RESULT_DEFERRED = 'deferred';
    public const RESULT_IGNORED  = 'ignored';
    public const RESULT_ERROR    = 'error';

    /** Éléments traités au plus par passage de l'action automatique. */
    public const QUEUE_BATCH = 50;

    /**
     * Durée maximale (secondes) d'un passage : au-delà, le reste attend le
     * passage suivant. Le cron de GLPI est partagé, une file qui s'éternise
     * retarde toutes les autres actions automatiques.
     */
    public const QUEUE_TIME_BUDGET = 40;

    /** Délai entre deux essais quand le service ne répond pas ou refuse l'accès. */
    public const RETRY_UNAVAILABLE = 300;
    public const RETRY_DENIED      = 900;

    /** Plafond du délai entre deux essais d'un élément en erreur. */
    public const RETRY_MAX_DELAY = 3600;

    /** Un élément en erreur depuis plus longtemps est retiré de la file. */
    public const QUEUE_MAX_AGE = 7 * 86400;

    /** Période relue dans l'agenda de chaque technicien (sens agenda -> GLPI). */
    public const PULL_PAST_DAYS   = 1;
    public const PULL_FUTURE_DAYS = 60;

    /** Durée maximale (secondes) de la lecture des agendas par passage. */
    public const PULL_TIME_BUDGET = 30;

    /**
     * Un rendez-vous envoyé depuis moins longtemps n'est pas considéré comme
     * supprimé s'il manque dans l'agenda : celui-ci peut tarder à le lister.
     */
    public const PULL_GRACE = 900;

    /** Durée de conservation du journal du plugin. */
    public const LOG_RETENTION = 30 * 86400;

    /** Durée donnée à un élément dont la fin n'est pas après le début. */
    public const DEFAULT_DURATION_MINUTES = 30;
}
