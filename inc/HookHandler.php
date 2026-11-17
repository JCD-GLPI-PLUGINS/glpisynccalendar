<?php

/**
 * Hooks GLPI : chaque création, modification ou suppression d'une tâche de
 * ticket ou d'un événement de planning est seulement NOTÉE dans la file.
 *
 * Aucun appel à l'agenda n'est fait ici : l'enregistrement de la tâche ne doit
 * ni ralentir ni échouer parce qu'Outlook ou Google est lent ou en panne. C'est
 * l'action automatique ProcessQueue qui pousse, en arrière-plan.
 */
class PluginGlpisyncCalendarHookHandler
{
    private static int $muted = 0;

    /**
     * Exécute une écriture GLPI sans la noter dans la file.
     *
     * Sert au sens agenda -> GLPI : ce que le plugin écrit lui-même dans GLPI
     * d'après l'agenda ne doit pas repartir vers l'agenda.
     *
     * @template T
     * @param callable():T $write
     * @return T
     */
    public static function muted(callable $write)
    {
        self::$muted++;
        try {
            return $write();
        } finally {
            self::$muted--;
        }
    }

    /**
     * Hooks `item_add` et `item_update`.
     */
    public static function onChange(CommonDBTM $item): void
    {
        self::enqueue(PluginGlpisyncCalendarConstants::ACTION_UPSERT, $item);
    }

    /**
     * Hooks `item_delete` et `item_purge`.
     */
    public static function onDelete(CommonDBTM $item): void
    {
        self::enqueue(PluginGlpisyncCalendarConstants::ACTION_DELETE, $item);
    }

    private static function enqueue(string $action, CommonDBTM $item): void
    {
        if (self::$muted > 0) {
            return;
        }

        if ($item instanceof TicketTask) {
            $itemtype = TicketTask::class;
        } elseif ($item instanceof PlanningExternalEvent) {
            $itemtype = PlanningExternalEvent::class;
        } else {
            return;
        }

        $item_id = (int) $item->getID();
        if ($item_id <= 0) {
            return;
        }

        try {
            if (!PluginGlpisyncCalendarConfig::isInstalled()) {
                return;
            }
            (new PluginGlpisyncCalendarQueueRepository())->enqueue($action, $itemtype, $item_id);
        } catch (Throwable $e) {
            // La tâche GLPI est enregistrée quoi qu'il arrive à la file.
            Toolbox::logInFile('glpisynccalendar', 'Mise en file impossible : ' . $e->getMessage() . "\n");
        }
    }
}
