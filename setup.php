<?php

define('PLUGIN_GLPISYNCCALENDAR_VERSION', '1.0.0_beta2');
define('PLUGIN_GLPISYNCCALENDAR_MIN_GLPI', '12.0.0');
define('PLUGIN_GLPISYNCCALENDAR_MAX_GLPI', '12.0.99');
define('PLUGIN_GLPISYNCCALENDAR_DIR', __DIR__);

/*
 * Clé du plugin = nom RÉEL de son dossier.
 *
 * Elle sert aux hooks et aux adresses (`/plugins/<clé>/...`). Écrite en dur avec
 * des majuscules alors que le dossier est en minuscules, elle donnait des
 * adresses introuvables sur un serveur Linux : le formulaire de configuration
 * et tous les boutons répondaient 404.
 */
define('PLUGIN_GLPISYNCCALENDAR_PLUGIN_KEY', basename(__DIR__));

require_once __DIR__ . '/inc/bootstrap.php';

function plugin_init_glpisynccalendar(): void
{
    global $PLUGIN_HOOKS;

    $plugin_key = PLUGIN_GLPISYNCCALENDAR_PLUGIN_KEY;

    // GLPI 12 contrôle lui-même l'origine des requêtes (Sec-Fetch-Site, Origin) :
    // plus de jeton CSRF, plus de déclaration de compatibilité à faire ici.
    $PLUGIN_HOOKS['config_page'][$plugin_key] = '../../front/config.form.php?forcetab='
        . urlencode(PluginGlpisyncCalendarConfig::FORCETAB);

    // Secret client Microsoft et clé du compte de service Google : chiffrés par
    // GLPI, avec sa propre clé.
    $PLUGIN_HOOKS['secured_configs'][PluginGlpisyncCalendarConstants::CONFIG_KEY]
        = PluginGlpisyncCalendarConstants::SECURED_CONFIGS;

    Plugin::registerClass(PluginGlpisyncCalendarConfig::class, ['addtabon' => Config::class]);
    Plugin::registerClass(PluginGlpisyncCalendarCronTask::class);

    /*
     * Tâches de ticket et événements de planning : chaque changement est noté
     * dans la file, l'action automatique ProcessQueue fait le reste.
     */
    $handler = PluginGlpisyncCalendarHookHandler::class;
    $watched = [TicketTask::class, PlanningExternalEvent::class];

    $PLUGIN_HOOKS['item_add'][$plugin_key]    = array_fill_keys($watched, [$handler, 'onChange']);
    $PLUGIN_HOOKS['item_update'][$plugin_key] = array_fill_keys($watched, [$handler, 'onChange']);
    $PLUGIN_HOOKS['item_delete'][$plugin_key] = array_fill_keys($watched, [$handler, 'onDelete']);
    $PLUGIN_HOOKS['item_purge'][$plugin_key]  = array_fill_keys($watched, [$handler, 'onDelete']);
}

function plugin_version_glpisynccalendar(): array
{
    return [
        'name'         => 'GLPI Sync Calendar',
        'version'      => PLUGIN_GLPISYNCCALENDAR_VERSION,
        'author'       => 'REINERT Joris',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/glpisynccalendar/src/branch/GLPI_12/docs/index.md',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_GLPISYNCCALENDAR_MIN_GLPI,
                'max' => PLUGIN_GLPISYNCCALENDAR_MAX_GLPI,
            ],
            'php' => [
                'min' => '8.3.0',
            ],
        ],
    ];
}

function plugin_glpisynccalendar_check_prerequisites(): bool
{
    if (!extension_loaded('curl') || !extension_loaded('openssl')) {
        echo 'Le plugin GLPI Sync Calendar a besoin des extensions PHP curl et openssl.';
        return false;
    }

    return true;
}

function plugin_glpisynccalendar_check_config(): bool
{
    return true;
}

/**
 * Adresse web du plugin, absolue.
 */
function plugin_glpisynccalendar_get_web_dir(): string
{
    global $CFG_GLPI;

    $base = trim((string) ($CFG_GLPI['url_base'] ?? ''));
    if ($base === '' || preg_match('#^https?://#i', $base) !== 1) {
        $base = (string) ($CFG_GLPI['root_doc'] ?? '');
    }

    return rtrim($base, '/') . '/plugins/' . PLUGIN_GLPISYNCCALENDAR_PLUGIN_KEY;
}
