<?php

class PluginGlpisyncCalendarQueueProcessor
{
    private PluginGlpisyncCalendarQueueRepository $queue_repository;
    private PluginGlpisyncCalendarSyncService $sync_service;

    public function __construct(
        ?PluginGlpisyncCalendarQueueRepository $queue_repository = null,
        ?PluginGlpisyncCalendarSyncService $sync_service = null
    ) {
        $this->queue_repository = $queue_repository ?? new PluginGlpisyncCalendarQueueRepository();
        $this->sync_service = $sync_service ?? new PluginGlpisyncCalendarSyncService();
    }

    /**
     * Deux issues possibles pour un élément qui n'a pas abouti :
     *
     *  - ATTENTE (`deferred`) : le problème n'est pas l'élément mais ce qui
     *    l'entoure — service en panne, connexion à corriger, accès pas encore
     *    accordé. L'élément reste en file SANS LIMITE et repart seul dès que ça
     *    remarche.
     *  - ERREUR : le fournisseur a refusé CET élément. Il est retenté, de plus en
     *    plus espacé (une heure au plus), et n'est retiré qu'au bout de
     *    QUEUE_MAX_AGE — un rendez-vous refusé depuis une semaine ne passera plus.
     *
     * Quand le service ne répond pas, le passage s'arrête là : chaque appel
     * suivant attendrait à son tour le délai de connexion, pour rien.
     *
     * @return array<string,int>
     */
    public function process(CronTask $task): array
    {
        $started = microtime(true);
        $stats = [
            'processed' => 0,
            'success'   => 0,
            'deferred'  => 0,
            'ignored'   => 0,
            'errors'    => 0,
            'dropped'   => 0,
            'unreachable' => 0,
        ];

        foreach ($this->queue_repository->fetchDue(PluginGlpisyncCalendarConstants::QUEUE_BATCH) as $row) {
            if ((microtime(true) - $started) > PluginGlpisyncCalendarConstants::QUEUE_TIME_BUDGET) {
                break;
            }

            $id = (int) $row['id'];
            try {
                $result = $this->sync_service->processQueueItem($row);
            } catch (Throwable $e) {
                $result = [
                    'status'  => PluginGlpisyncCalendarConstants::RESULT_ERROR,
                    'message' => $e->getMessage(),
                ];
            }

            $status = (string) ($result['status'] ?? PluginGlpisyncCalendarConstants::RESULT_ERROR);
            $message = (string) ($result['message'] ?? '');
            $user_id = isset($result['user_id']) ? (int) $result['user_id'] : null;

            $stats['processed']++;
            $task->addVolume(1);

            if ($status === PluginGlpisyncCalendarConstants::RESULT_SUCCESS) {
                $this->queue_repository->markDone($id);
                $stats['success']++;
                continue;
            }

            if ($status === PluginGlpisyncCalendarConstants::RESULT_IGNORED) {
                $this->queue_repository->markDone($id);
                $stats['ignored']++;
                continue;
            }

            if ($status === PluginGlpisyncCalendarConstants::RESULT_DEFERRED) {
                $this->queue_repository->retryLater(
                    $id,
                    (int) ($result['retry_in'] ?? PluginGlpisyncCalendarConstants::RETRY_UNAVAILABLE),
                    $message
                );
                $stats['deferred']++;

                if (!empty($result['unreachable'])) {
                    $stats['unreachable'] = 1;
                    break;
                }
                continue;
            }

            $stats['errors']++;
            $attempts = ((int) $row['attempts']) + 1;
            $queued_since = strtotime((string) ($row['date_creation'] ?? '')) ?: time();
            $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();

            if (($now - $queued_since) > PluginGlpisyncCalendarConstants::QUEUE_MAX_AGE) {
                $this->queue_repository->markDone($id);
                $stats['dropped']++;
                PluginGlpisyncCalendarLogger::log(
                    'error',
                    sprintf(
                        'Élément retiré de la file (%s n° %d) : en erreur depuis plus de 7 jours. %s',
                        (string) ($row['itemtype'] ?? ''),
                        (int) ($row['items_id'] ?? 0),
                        $message
                    ),
                    $user_id
                );
                continue;
            }

            $this->queue_repository->retryLater($id, $this->computeBackoffDelay($attempts), $message, $attempts);

            // Une ligne au journal au premier échec, pas à chaque nouvel essai.
            if ($attempts === 1) {
                PluginGlpisyncCalendarLogger::log(
                    'error',
                    sprintf(
                        'Envoi refusé (%s n° %d) : %s',
                        (string) ($row['itemtype'] ?? ''),
                        (int) ($row['items_id'] ?? 0),
                        $message
                    ),
                    $user_id
                );
            }
        }

        return $stats;
    }

    /**
     * 5, 10, 20, 40 minutes, puis une heure.
     */
    private function computeBackoffDelay(int $attempts): int
    {
        $steps = min(5, max(1, $attempts));
        return min(PluginGlpisyncCalendarConstants::RETRY_MAX_DELAY, 300 * (2 ** ($steps - 1)));
    }
}

class PluginGlpisyncCalendarCronTask
{
    public static function cronInfo($name): array
    {
        if ($name === 'ProcessQueue') {
            return [
                'description' => 'Pousse les tâches planifiées de GLPI dans l’agenda d’entreprise des techniciens',
                'parameter'   => '',
            ];
        }

        return [];
    }

    public static function cronProcessQueue(CronTask $task): int
    {
        // Tables absentes (fichiers mis à jour sans réinstallation) : rien à faire,
        // et surtout pas d'erreur à chaque passage.
        if (!PluginGlpisyncCalendarConfig::isInstalled()) {
            return 0;
        }

        $started = microtime(true);
        PluginGlpisyncCalendarLogger::purgeOld();
        // D'abord GLPI -> agenda : une modification faite dans GLPI passe avant
        // ce que l'agenda pourrait dire du même rendez-vous.
        $stats = (new PluginGlpisyncCalendarQueueProcessor())->process($task);

        // Puis agenda -> GLPI, si ce sens est activé et que le service répond.
        $pull = ['users' => 0, 'imported' => 0, 'updated' => 0, 'removed' => 0, 'errors' => 0];
        if (PluginGlpisyncCalendarConfig::isPullEnabled() && $stats['unreachable'] === 0) {
            $pull = (new PluginGlpisyncCalendarPullService())->run(
                microtime(true) + PluginGlpisyncCalendarConstants::PULL_TIME_BUDGET
            );
            $task->addVolume($pull['imported'] + $pull['updated'] + $pull['removed']);
        }

        $changed = $pull['imported'] + $pull['updated'] + $pull['removed'];
        if ($stats['processed'] === 0 && $changed === 0 && $pull['errors'] === 0) {
            return 0;
        }

        $task->log(sprintf(
            'Vers l’agenda : %d traités, %d synchronisés, %d ignorés, %d en attente, %d en erreur, %d retirés. '
            . 'Depuis l’agenda : %d agendas lus, %d importés, %d mis à jour, %d retirés, %d en erreur. Durée %.1f s',
            $stats['processed'],
            $stats['success'],
            $stats['ignored'],
            $stats['deferred'],
            $stats['errors'],
            $stats['dropped'],
            $pull['users'],
            $pull['imported'],
            $pull['updated'],
            $pull['removed'],
            $pull['errors'],
            microtime(true) - $started
        ));

        return ($stats['errors'] > 0 || $stats['deferred'] > 0 || $pull['errors'] > 0) ? -1 : 1;
    }
}
