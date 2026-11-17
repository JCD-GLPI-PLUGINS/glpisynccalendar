<?php

/**
 * Journal du plugin, affiché dans la page de configuration (« Dernières erreurs »).
 */
class PluginGlpisyncCalendarLogger
{
    public static function log(string $level, string $message, ?int $user_id = null): void
    {
        global $DB;

        if (!PluginGlpisyncCalendarConfig::isInstalled()) {
            return;
        }

        $DB->insert(PluginGlpisyncCalendarConstants::TABLE_LOGS, [
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'users_id'      => (int) $user_id,
            'level'         => strtolower($level),
            'message'       => $message,
        ]);
    }

    /**
     * Comme `log`, sauf si le même message a déjà été noté dans les 6 dernières
     * heures : un problème qui dure est retenté toutes les quelques minutes, il
     * n'a pas à remplir le journal.
     */
    public static function logOnce(string $level, string $message, ?int $user_id = null): void
    {
        global $DB;

        if (!PluginGlpisyncCalendarConfig::isInstalled()) {
            return;
        }

        $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();
        $recent = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => PluginGlpisyncCalendarConstants::TABLE_LOGS,
            'WHERE'  => [
                'users_id'      => (int) $user_id,
                'message'       => $message,
                'date_creation' => ['>=', date('Y-m-d H:i:s', $now - 6 * 3600)],
            ],
            'LIMIT'  => 1,
        ]);
        if (count($recent) > 0) {
            return;
        }

        self::log($level, $message, $user_id);
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public static function getRecent(int $limit = 10): array
    {
        global $DB;

        if (!PluginGlpisyncCalendarConfig::isInstalled()) {
            return [];
        }

        $rows = [];
        $iterator = $DB->request([
            'FROM'  => PluginGlpisyncCalendarConstants::TABLE_LOGS,
            'ORDER' => ['id DESC'],
            'LIMIT' => max(1, $limit),
        ]);
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    public static function purgeOld(): void
    {
        global $DB;

        $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();
        $DB->delete(PluginGlpisyncCalendarConstants::TABLE_LOGS, [
            'date_creation' => [
                '<',
                date('Y-m-d H:i:s', $now - PluginGlpisyncCalendarConstants::LOG_RETENTION),
            ],
        ]);
    }
}
