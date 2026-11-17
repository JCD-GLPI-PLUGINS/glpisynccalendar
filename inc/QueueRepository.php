<?php

/**
 * File d'attente : une ligne par élément GLPI à mettre en accord avec l'agenda.
 */
class PluginGlpisyncCalendarQueueRepository
{
    public function enqueue(string $action, string $itemtype, int $item_id): void
    {
        global $DB;

        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $values = [
            'action'        => $action,
            'date_creation' => $now,
            'attempts'      => 0,
            'next_try_at'   => $now,
            'last_error'    => null,
        ];

        /*
         * Une ligne attend déjà pour cet élément : on la remet à neuf au lieu
         * d'en empiler une seconde. Le traitement relit l'état actuel de
         * l'élément, la dernière demande suffit donc toujours.
         *
         * `date_creation` repart de maintenant — c'est elle qui mesure depuis
         * quand la ligne échoue (voir QueueProcessor).
         */
        $existing = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => PluginGlpisyncCalendarConstants::TABLE_QUEUE,
            'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $item_id],
            'LIMIT'  => 1,
        ]);
        foreach ($existing as $row) {
            $DB->update(PluginGlpisyncCalendarConstants::TABLE_QUEUE, $values, ['id' => (int) $row['id']]);
            return;
        }

        $DB->insert(
            PluginGlpisyncCalendarConstants::TABLE_QUEUE,
            $values + ['itemtype' => $itemtype, 'items_id' => $item_id]
        );
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public function fetchDue(int $limit): array
    {
        global $DB;

        $rows = [];
        $iterator = $DB->request([
            'FROM'  => PluginGlpisyncCalendarConstants::TABLE_QUEUE,
            'WHERE' => [
                'next_try_at' => ['<=', $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')],
            ],
            'ORDER' => ['next_try_at ASC', 'id ASC'],
            'LIMIT' => max(1, $limit),
        ]);
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function markDone(int $id): void
    {
        global $DB;

        $DB->delete(PluginGlpisyncCalendarConstants::TABLE_QUEUE, ['id' => $id]);
    }

    /**
     * Nouvel essai plus tard. `$attempts` n'est renseigné que pour une erreur
     * propre à l'élément : une attente (service en panne, accès pas encore
     * accordé) ne compte pas comme un échec de l'élément.
     */
    public function retryLater(int $id, int $delay_seconds, string $last_error, ?int $attempts = null): void
    {
        global $DB;

        $base = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();
        $values = [
            'next_try_at' => date('Y-m-d H:i:s', $base + max(60, $delay_seconds)),
            'last_error'  => $last_error !== '' ? $last_error : null,
        ];
        if ($attempts !== null) {
            $values['attempts'] = $attempts;
        }

        $DB->update(PluginGlpisyncCalendarConstants::TABLE_QUEUE, $values, ['id' => $id]);
    }

    /**
     * Une modification de cet élément attend-elle d'être envoyée ?
     */
    public function isPending(string $itemtype, int $item_id): bool
    {
        return countElementsInTable(
            PluginGlpisyncCalendarConstants::TABLE_QUEUE,
            ['itemtype' => $itemtype, 'items_id' => $item_id]
        ) > 0;
    }

    public function countPending(): int
    {
        return (int) countElementsInTable(PluginGlpisyncCalendarConstants::TABLE_QUEUE);
    }

    /**
     * Remet en file les éléments À VENIR d'un technicien.
     *
     * Seulement ceux qui ne sont pas terminés : rejouer tout l'historique
     * remplirait son agenda de centaines de rendez-vous passés.
     */
    public function enqueueUpcomingForUser(int $user_id): int
    {
        global $DB;

        if ($user_id <= 0) {
            return 0;
        }

        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $count = 0;

        foreach (
            [
                [TicketTask::class, 'glpi_tickettasks', 'users_id_tech'],
                [PlanningExternalEvent::class, 'glpi_planningexternalevents', 'users_id'],
            ] as [$itemtype, $table, $user_field]
        ) {
            if (!$DB->tableExists($table)) {
                continue;
            }

            $iterator = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => $table,
                'WHERE'  => [
                    $user_field => $user_id,
                    ['NOT' => ['begin' => null]],
                    'end' => ['>=', $now],
                ],
            ]);

            foreach ($iterator as $row) {
                $this->enqueue(PluginGlpisyncCalendarConstants::ACTION_UPSERT, $itemtype, (int) $row['id']);
                $count++;
            }
        }

        return $count;
    }
}
