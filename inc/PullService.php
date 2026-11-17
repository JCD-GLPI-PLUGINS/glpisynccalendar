<?php

/**
 * Sens agenda -> GLPI.
 *
 * À chaque passage, l'agenda de chaque technicien synchronisé est relu sur une
 * période (hier -> dans 60 jours) et comparé à ce que GLPI en connaît :
 *
 *  - un rendez-vous créé DANS L'AGENDA devient un événement de planning GLPI du
 *    technicien ; modifié dans l'agenda, il est mis à jour ; supprimé dans
 *    l'agenda, il est retiré de GLPI ;
 *  - un rendez-vous venu DE GLPI (tâche de ticket, événement de planning) et
 *    déplacé dans l'agenda : en sens « les deux », ses nouvelles dates sont
 *    reportées dans GLPI. Supprimé dans l'agenda, il y est recréé — GLPI reste
 *    maître de ses tâches.
 *
 * Une modification faite dans GLPI et pas encore envoyée a toujours la
 * priorité : l'élément qui attend dans la file n'est pas touché ici.
 *
 * L'agenda est relu en entier plutôt que suivi par « jetons de changement » :
 * c'est un appel de plus par technicien, mais aucun état à garder d'un passage
 * à l'autre, donc rien qui puisse se désynchroniser.
 */
class PluginGlpisyncCalendarPullService
{
    /** @var (callable(string):PluginGlpisyncCalendarCalendarClient)|null */
    private $client_factory;
    private PluginGlpisyncCalendarSyncService $sync_service;
    private PluginGlpisyncCalendarQueueRepository $queue;

    /** @var array<string,int> */
    private array $stats = [];

    /**
     * @param (callable(string):PluginGlpisyncCalendarCalendarClient)|null $client_factory
     */
    public function __construct(
        ?callable $client_factory = null,
        ?PluginGlpisyncCalendarSyncService $sync_service = null,
        ?PluginGlpisyncCalendarQueueRepository $queue = null
    ) {
        $this->client_factory = $client_factory;
        $this->sync_service = $sync_service ?? new PluginGlpisyncCalendarSyncService($client_factory);
        $this->queue = $queue ?? new PluginGlpisyncCalendarQueueRepository();
    }

    private function client(string $provider): PluginGlpisyncCalendarCalendarClient
    {
        return $this->client_factory !== null
            ? ($this->client_factory)($provider)
            : PluginGlpisyncCalendarConfig::getClient($provider);
    }

    /**
     * @param float $deadline instant (microtime) à ne pas dépasser
     * @return array<string,int> `users`, `imported`, `updated`, `removed`, `errors`
     */
    public function run(float $deadline): array
    {
        $this->stats = ['users' => 0, 'imported' => 0, 'updated' => 0, 'removed' => 0, 'errors' => 0];

        $users = PluginGlpisyncCalendarUserState::getAll();
        if (count($users) === 0) {
            return $this->stats;
        }

        /*
         * Si le temps a manqué au passage précédent, on reprend après le dernier
         * technicien traité : sinon les derniers de la liste ne seraient jamais lus.
         */
        $cursor = PluginGlpisyncCalendarConfig::getPullCursor();
        $ordered = [];
        foreach ($users as $user_id => $provider) {
            if ($user_id > $cursor) {
                $ordered[$user_id] = $provider;
            }
        }
        $ordered += $users;

        $unusable = [];
        $last = 0;
        $complete = true;

        foreach ($ordered as $user_id => $provider) {
            if (microtime(true) > $deadline) {
                $complete = false;
                break;
            }
            // Une invitation ne donne aucun accès à l'agenda : rien à lire.
            if ($provider === PluginGlpisyncCalendarConstants::PROVIDER_INVITE || isset($unusable[$provider])) {
                continue;
            }

            try {
                $this->pullUser((int) $user_id, $provider);
                $this->stats['users']++;
            } catch (PluginGlpisyncCalendarApiException $e) {
                $this->stats['errors']++;
                $kind = $e->getKind();

                // Service en panne : inutile d'interroger les suivants.
                if ($kind === PluginGlpisyncCalendarApiException::UNREACHABLE) {
                    $complete = false;
                    break;
                }
                // Connexion à corriger : vaut pour tout cet agenda.
                if ($kind === PluginGlpisyncCalendarApiException::CONFIG) {
                    $unusable[$provider] = true;
                    PluginGlpisyncCalendarLogger::logOnce('error', $e->getMessage());
                } else {
                    PluginGlpisyncCalendarUserState::markError((int) $user_id, $e->getMessage());
                    PluginGlpisyncCalendarLogger::logOnce('error', $e->getMessage(), (int) $user_id);
                }
            } catch (Throwable $e) {
                $this->stats['errors']++;
                PluginGlpisyncCalendarLogger::logOnce(
                    'error',
                    'Lecture de l’agenda impossible : ' . $e->getMessage(),
                    (int) $user_id
                );
            }
            $last = (int) $user_id;
        }

        PluginGlpisyncCalendarConfig::setPullCursor($complete ? 0 : $last);

        return $this->stats;
    }

    /**
     * @throws PluginGlpisyncCalendarApiException
     */
    private function pullUser(int $user_id, string $provider): void
    {
        $client = $this->client($provider);
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);
        $from = $now->modify('-' . PluginGlpisyncCalendarConstants::PULL_PAST_DAYS . ' days');
        $to = $now->modify('+' . PluginGlpisyncCalendarConstants::PULL_FUTURE_DAYS . ' days');

        [$mailbox, $events] = PluginGlpisyncCalendarUserState::tryMailboxes(
            $user_id,
            static fn (string $address): array => $client->listEvents(
                $address,
                $from->format('Y-m-d\TH:i:s'),
                $to->format('Y-m-d\TH:i:s')
            )
        );

        $both = PluginGlpisyncCalendarConfig::getDirection() === PluginGlpisyncCalendarConstants::DIRECTION_BOTH;
        $mappings = PluginGlpisyncCalendarEventMap::forUser($user_id, $provider);
        $seen = [];

        $private_mode = PluginGlpisyncCalendarConfig::getPrivateMode();

        foreach ($events as $event) {
            $mapping = $mappings[$event['id']] ?? null;

            /*
             * Rendez-vous marqué privé par le technicien (jamais un rendez-vous
             * venu de GLPI) : selon le réglage, ignoré — une copie déjà importée
             * sera alors retirée plus bas — ou réduit à son créneau.
             */
            $from_glpi = $mapping !== null
                && (string) $mapping['origin'] === PluginGlpisyncCalendarEventMap::ORIGIN_GLPI;
            $private = !empty($event['private'])
                && !$from_glpi
                && $private_mode !== PluginGlpisyncCalendarConstants::PRIVATE_FULL;
            if ($private) {
                if ($private_mode === PluginGlpisyncCalendarConstants::PRIVATE_SKIP) {
                    continue;
                }
                $event = [
                    'subject'  => PluginGlpisyncCalendarConstants::PRIVATE_SUBJECT,
                    'preview'  => '',
                    'location' => '',
                ] + $event;
            }

            $seen[$event['id']] = true;

            if ($mapping === null) {
                /*
                 * Rendez-vous que GLPI ne connaît pas. S'il porte le préfixe des
                 * rendez-vous envoyés par GLPI, c'est l'un des nôtres dont la
                 * correspondance a été perdue : l'importer en ferait un doublon.
                 */
                if (!str_starts_with($event['subject'], PluginGlpisyncCalendarConstants::SUBJECT_PREFIX)) {
                    $this->import($user_id, $provider, $mailbox, $event, $private);
                }
            } elseif ((string) $mapping['origin'] === PluginGlpisyncCalendarEventMap::ORIGIN_AGENDA) {
                $this->refreshImported($mapping, $event, $private);
            } elseif ($both) {
                $this->applyDates($mapping, $event);
            }
        }

        // Ce que GLPI connaît et que l'agenda ne montre plus sur la période.
        foreach ($mappings as $event_id => $mapping) {
            if (isset($seen[$event_id])) {
                continue;
            }

            if ((string) $mapping['origin'] === PluginGlpisyncCalendarEventMap::ORIGIN_AGENDA) {
                $this->removeImported($mapping, $from, $to);
            } elseif ($both) {
                $this->restoreDeleted($mapping, $from, $to);
            }
        }

        PluginGlpisyncCalendarUserState::markSynced($user_id);
    }

    /**
     * Rendez-vous créé dans l'agenda : nouvel événement de planning GLPI.
     *
     * @param array<string,mixed> $event rendez-vous normalisé
     */
    private function import(int $user_id, string $provider, string $mailbox, array $event, bool $private): void
    {
        $period = PluginGlpisyncCalendarEventData::toGlpiPeriod($event);
        if ($period === null) {
            return;
        }

        $user = new User();
        $entity_id = $user->getFromDB($user_id) ? (int) ($user->fields['entities_id'] ?? 0) : 0;

        $planning = new PlanningExternalEvent();
        $item_id = (int) PluginGlpisyncCalendarHookHandler::muted(static fn () => $planning->add([
            'name'           => $event['subject'],
            'text'           => self::describe($event),
            'users_id'       => $user_id,
            'entities_id'    => max(0, $entity_id),
            'is_recursive'   => 1,
            'plan'           => $period,
            '_no_check_plan' => 1,
        ]));
        if ($item_id <= 0) {
            $this->stats['errors']++;
            return;
        }

        PluginGlpisyncCalendarEventMap::save(
            PlanningExternalEvent::class,
            $item_id,
            $user_id,
            $provider,
            $mailbox,
            (string) $event['id'],
            PluginGlpisyncCalendarEventData::hash($event),
            PluginGlpisyncCalendarEventMap::ORIGIN_AGENDA,
            $private
        );
        $this->stats['imported']++;
    }

    /**
     * Rendez-vous d'agenda déjà importé : mis à jour s'il a changé là-bas.
     *
     * @param array<string,mixed> $mapping
     * @param array<string,mixed> $event rendez-vous normalisé
     */
    private function refreshImported(array $mapping, array $event, bool $private): void
    {
        $item_id = (int) $mapping['items_id'];
        $hash = PluginGlpisyncCalendarEventData::hash($event);
        if (
            $hash === (string) $mapping['hash']
            || $this->queue->isPending(PlanningExternalEvent::class, $item_id)
        ) {
            return;
        }

        $period = PluginGlpisyncCalendarEventData::toGlpiPeriod($event);
        if ($period === null) {
            return;
        }

        $planning = new PlanningExternalEvent();
        if (!$planning->getFromDB($item_id)) {
            // Copie GLPI disparue : la correspondance est oubliée, il sera réimporté.
            PluginGlpisyncCalendarEventMap::remove((int) $mapping['id']);
            return;
        }

        $updated = PluginGlpisyncCalendarHookHandler::muted(static fn () => $planning->update([
            'id'             => $item_id,
            'name'           => $event['subject'],
            'text'           => self::describe($event),
            'plan'           => $period,
            '_no_check_plan' => 1,
        ]));
        if (!$updated) {
            $this->stats['errors']++;
            return;
        }

        PluginGlpisyncCalendarEventMap::setHash((int) $mapping['id'], $hash, $private);
        $this->stats['updated']++;
    }

    /**
     * Rendez-vous venu de GLPI et déplacé dans l'agenda : ses dates reviennent
     * dans GLPI. Seules les dates suivent ; l'objet et le contenu restent ceux
     * de GLPI.
     *
     * @param array<string,mixed> $mapping
     * @param array<string,mixed> $event rendez-vous normalisé
     */
    private function applyDates(array $mapping, array $event): void
    {
        $itemtype = (string) $mapping['itemtype'];
        $item_id = (int) $mapping['items_id'];

        if (
            !empty($event['all_day'])   // passé en « journée entière » : une tâche a des heures
            || !in_array($itemtype, [TicketTask::class, PlanningExternalEvent::class], true)
            || $this->queue->isPending($itemtype, $item_id)
        ) {
            return;
        }

        /** @var TicketTask|PlanningExternalEvent $item */
        $item = new $itemtype();
        $current = $item->getFromDB($item_id) ? PluginGlpisyncCalendarEventData::period($item->fields) : null;
        if ($current === null) {
            return;
        }

        $current = PluginGlpisyncCalendarEventData::periodToUtc($current);
        if ($current['start'] === $event['start'] && $current['end'] === $event['end']) {
            return;
        }

        $period = PluginGlpisyncCalendarEventData::toGlpiPeriod($event);
        if ($period === null) {
            return;
        }

        $input = ['id' => $item_id, 'plan' => $period];
        if ($item instanceof TicketTask) {
            // Comme le formulaire de tâche : GLPI attend le ticket et le technicien,
            // et recalcule la durée de la tâche d'après ses dates.
            $input['tickets_id'] = (int) ($item->fields['tickets_id'] ?? 0);
            $input['users_id_tech'] = (int) ($item->fields['users_id_tech'] ?? 0);
            $input['_disablenotif'] = true;
        } else {
            $input['_no_check_plan'] = 1;
        }

        if (!PluginGlpisyncCalendarHookHandler::muted(static fn () => $item->update($input))) {
            $this->stats['errors']++;
            return;
        }

        // L'agenda a déjà ces dates : l'empreinte est mise à jour pour ne rien renvoyer.
        $fresh = new $itemtype();
        $hash = $fresh->getFromDB($item_id) ? $this->sync_service->currentHash($fresh) : null;
        PluginGlpisyncCalendarEventMap::setHash((int) $mapping['id'], (string) $hash);
        $this->stats['updated']++;
    }

    /**
     * Rendez-vous d'agenda que l'agenda ne montre plus : supprimé là-bas, donc
     * retiré de GLPI. Hors de la période relue, on ne peut rien conclure.
     *
     * @param array<string,mixed> $mapping
     */
    private function removeImported(array $mapping, DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        $planning = new PlanningExternalEvent();
        if (!$planning->getFromDB((int) $mapping['items_id'])) {
            PluginGlpisyncCalendarEventMap::remove((int) $mapping['id']);
            return;
        }
        if (!self::overlaps($planning->fields, $from, $to)) {
            return;
        }

        PluginGlpisyncCalendarEventMap::remove((int) $mapping['id']);
        PluginGlpisyncCalendarHookHandler::muted(
            static fn () => $planning->delete(['id' => (int) $planning->getID()], true)
        );
        $this->stats['removed']++;
    }

    /**
     * Rendez-vous venu de GLPI que l'agenda ne montre plus : supprimé là-bas.
     * GLPI reste maître de ses tâches, il est donc renvoyé.
     *
     * L'empreinte est vidée et l'élément remis en file : l'envoi tentera une
     * mise à jour, et ne recréera le rendez-vous que s'il a vraiment disparu —
     * pas de doublon s'il a seulement été repoussé au-delà de la période relue.
     *
     * @param array<string,mixed> $mapping
     */
    private function restoreDeleted(array $mapping, DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        $itemtype = (string) $mapping['itemtype'];
        $item_id = (int) $mapping['items_id'];
        if (
            !in_array($itemtype, [TicketTask::class, PlanningExternalEvent::class], true)
            || (string) $mapping['hash'] === ''
            || $this->queue->isPending($itemtype, $item_id)
        ) {
            return;
        }

        // Tout juste créé : l'agenda peut mettre un moment à le lister.
        $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();
        $touched = strtotime((string) ($mapping['date_mod'] ?? '')) ?: 0;
        if (($now - $touched) < PluginGlpisyncCalendarConstants::PULL_GRACE) {
            return;
        }

        /** @var TicketTask|PlanningExternalEvent $item */
        $item = new $itemtype();
        if (!$item->getFromDB($item_id) || !self::overlaps($item->fields, $from, $to)) {
            return;
        }

        PluginGlpisyncCalendarEventMap::setHash((int) $mapping['id'], '');
        $this->queue->enqueue(PluginGlpisyncCalendarConstants::ACTION_UPSERT, $itemtype, $item_id);
        $this->stats['updated']++;
    }

    /**
     * L'élément GLPI tombe-t-il dans la période relue ?
     *
     * @param array<string,mixed> $fields
     */
    private static function overlaps(array $fields, DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        $period = PluginGlpisyncCalendarEventData::period($fields);

        return $period !== null && $period[0] < $to && $period[1] > $from;
    }

    /**
     * Texte de l'événement GLPI : lieu et début du contenu du rendez-vous.
     *
     * @param array<string,mixed> $event rendez-vous normalisé
     */
    private static function describe(array $event): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $lines = [];
        if ((string) ($event['location'] ?? '') !== '') {
            $lines[] = '<p><b>Lieu :</b> ' . $escape((string) $event['location']) . '</p>';
        }
        if ((string) ($event['preview'] ?? '') !== '') {
            $lines[] = '<p>' . nl2br($escape((string) $event['preview']), false) . '</p>';
        }

        return implode('', $lines);
    }
}
