<?php

if (!defined('PLUGIN_GLPISYNCCALENDAR_VERSION')) {
    require_once __DIR__ . '/setup.php';
}

function plugin_glpisynccalendar_install(): bool
{
    global $DB;

    plugin_glpisynccalendar_remove_legacy();

    $sign = DBConnection::getDefaultPrimaryKeySignOption();
    $options = sprintf(
        'ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s ROW_FORMAT=DYNAMIC',
        DBConnection::getDefaultCharset(),
        DBConnection::getDefaultCollation()
    );

    $tables = [
        // Techniciens synchronisés et leur agenda : la présence de la ligne vaut autorisation.
        PluginGlpisyncCalendarConstants::TABLE_USERS => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `users_id` int {$sign} NOT NULL DEFAULT '0',
            `provider` varchar(20) NOT NULL DEFAULT 'microsoft',
            `mailbox` varchar(255) DEFAULT NULL,
            `last_sync_at` timestamp NULL DEFAULT NULL,
            `last_error` text DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `users_id` (`users_id`)",

        // Où se trouve le rendez-vous de chaque élément GLPI.
        PluginGlpisyncCalendarConstants::TABLE_EVENTS => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `itemtype` varchar(100) NOT NULL,
            `items_id` int {$sign} NOT NULL DEFAULT '0',
            `users_id` int {$sign} NOT NULL DEFAULT '0',
            `provider` varchar(20) NOT NULL,
            `mailbox` varchar(255) NOT NULL,
            `event_id` text NOT NULL,
            `hash` char(64) NOT NULL,
            `origin` varchar(3) NOT NULL DEFAULT 'out',
            `private` tinyint NOT NULL DEFAULT '0',
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `item` (`itemtype`, `items_id`, `users_id`)",

        PluginGlpisyncCalendarConstants::TABLE_QUEUE => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `itemtype` varchar(100) NOT NULL,
            `items_id` int {$sign} NOT NULL DEFAULT '0',
            `action` varchar(20) NOT NULL,
            `attempts` int NOT NULL DEFAULT '0',
            `date_creation` timestamp NULL DEFAULT NULL,
            `next_try_at` timestamp NULL DEFAULT NULL,
            `last_error` text DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `item` (`itemtype`, `items_id`),
            KEY `next_try_at` (`next_try_at`)",

        PluginGlpisyncCalendarConstants::TABLE_LOGS => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `date_creation` timestamp NULL DEFAULT NULL,
            `users_id` int {$sign} NOT NULL DEFAULT '0',
            `level` varchar(16) NOT NULL,
            `message` text NOT NULL,
            PRIMARY KEY (`id`),
            KEY `date_creation` (`date_creation`)",
    ];

    // Créées si absentes, jamais recréées : une réinstallation par-dessus
    // garde les techniciens choisis et les rendez-vous déjà posés.
    foreach ($tables as $name => $columns) {
        $DB->doQuery(sprintf('CREATE TABLE IF NOT EXISTS `%s` (%s) %s', $name, $columns, $options));
    }

    CronTask::register(
        PluginGlpisyncCalendarCronTask::class,
        'ProcessQueue',
        5 * MINUTE_TIMESTAMP,
        [
            'comment' => 'Pousse les tâches planifiées de GLPI dans l’agenda d’entreprise des techniciens',
            'mode'    => CronTask::MODE_EXTERNAL,
        ]
    );

    return true;
}

function plugin_glpisynccalendar_uninstall(): bool
{
    global $DB;

    plugin_glpisynccalendar_remove_legacy();

    $migration = new Migration(PLUGIN_GLPISYNCCALENDAR_VERSION);
    foreach (
        [
            PluginGlpisyncCalendarConstants::TABLE_USERS,
            PluginGlpisyncCalendarConstants::TABLE_EVENTS,
            PluginGlpisyncCalendarConstants::TABLE_QUEUE,
            PluginGlpisyncCalendarConstants::TABLE_LOGS,
        ] as $table
    ) {
        $migration->dropTable($table);
    }
    $migration->executeMigration();

    CronTask::unregister(PLUGIN_GLPISYNCCALENDAR_PLUGIN_KEY);

    $DB->delete(Config::getTable(), ['context' => PluginGlpisyncCalendarConstants::CONFIG_CONTEXT]);

    return true;
}

/**
 * Retire ce que les versions précédentes ont laissé : tables de l'ancienne
 * liaison individuelle, réglages des comptes pro/famille, droit de profil.
 */
function plugin_glpisynccalendar_remove_legacy(): void
{
    global $DB;

    $migration = new Migration(PLUGIN_GLPISYNCCALENDAR_VERSION);
    foreach (PluginGlpisyncCalendarConstants::LEGACY_TABLES as $table) {
        $migration->dropTable($table);
    }
    $migration->executeMigration();

    $DB->delete(Config::getTable(), ['context' => PluginGlpisyncCalendarConstants::LEGACY_CONFIG_CONTEXT]);

    (new ProfileRight())->deleteByCriteria(['name' => PluginGlpisyncCalendarConstants::LEGACY_RIGHT]);
}
