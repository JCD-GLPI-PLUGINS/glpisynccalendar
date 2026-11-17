<?php

/**
 * Table de correspondance : quel rendez-vous d'agenda va avec quel élément GLPI.
 *
 * Chaque ligne dit aussi où le rendez-vous a été CRÉÉ (`origin`) :
 *  - `out` : dans GLPI (tâche de ticket, événement de planning), puis poussé
 *    dans l'agenda ;
 *  - `in`  : dans l'agenda, puis importé dans GLPI comme événement de planning.
 *
 * C'est le côté d'origine qui fait foi pour l'existence du rendez-vous : on ne
 * le supprime que là où il a été créé.
 */
class PluginGlpisyncCalendarEventMap
{
    public const ORIGIN_GLPI   = 'out';
    public const ORIGIN_AGENDA = 'in';

    /**
     * @return array<string,mixed>|null
     */
    public static function get(string $itemtype, int $item_id, int $user_id): ?array
    {
        foreach (self::forItem($itemtype, $item_id) as $row) {
            if ((int) $row['users_id'] === $user_id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public static function forItem(string $itemtype, int $item_id): array
    {
        return self::find(['itemtype' => $itemtype, 'items_id' => $item_id]);
    }

    /**
     * Rendez-vous d'un technicien dans un agenda, par identifiant de rendez-vous.
     *
     * @return array<string, array<string,mixed>>
     */
    public static function forUser(int $user_id, string $provider): array
    {
        $rows = [];
        foreach (self::find(['users_id' => $user_id, 'provider' => $provider]) as $row) {
            $rows[(string) $row['event_id']] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string,mixed> $where
     * @return array<int, array<string,mixed>>
     */
    private static function find(array $where): array
    {
        global $DB;

        $rows = [];
        $iterator = $DB->request([
            'FROM'  => PluginGlpisyncCalendarConstants::TABLE_EVENTS,
            'WHERE' => $where,
        ]);
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    public static function save(
        string $itemtype,
        int $item_id,
        int $user_id,
        string $provider,
        string $mailbox,
        string $event_id,
        string $hash,
        string $origin,
        bool $private = false
    ): void {
        global $DB;

        $data = [
            'itemtype' => $itemtype,
            'items_id' => $item_id,
            'users_id' => $user_id,
            'provider' => $provider,
            'mailbox'  => $mailbox,
            'event_id' => $event_id,
            'hash'     => $hash,
            'origin'   => $origin,
            // Rendez-vous privé dont GLPI ne montre que le créneau : en lecture seule ici.
            'private'  => $private ? 1 : 0,
            'date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ];

        $existing = self::get($itemtype, $item_id, $user_id);
        if ($existing !== null) {
            $DB->update(PluginGlpisyncCalendarConstants::TABLE_EVENTS, $data, ['id' => (int) $existing['id']]);
            return;
        }

        $DB->insert(PluginGlpisyncCalendarConstants::TABLE_EVENTS, $data);
    }

    /**
     * Change l'empreinte d'une ligne. Une empreinte vide force la prochaine
     * synchronisation à réécrire le rendez-vous, sans rien comparer.
     */
    public static function setHash(int $id, string $hash, ?bool $private = null): void
    {
        global $DB;

        $values = ['hash' => $hash];
        if ($private !== null) {
            $values['private'] = $private ? 1 : 0;
        }

        $DB->update(PluginGlpisyncCalendarConstants::TABLE_EVENTS, $values, ['id' => $id]);
    }

    public static function remove(int $id): void
    {
        global $DB;

        $DB->delete(PluginGlpisyncCalendarConstants::TABLE_EVENTS, ['id' => $id]);
    }
}
