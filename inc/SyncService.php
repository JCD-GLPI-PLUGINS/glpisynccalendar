<?php

use Glpi\RichText\RichText;

/**
 * Sens GLPI -> agenda d'entreprise (Outlook ou Google Agenda).
 *
 * Une tâche de ticket ou un événement de planning attribué à un technicien
 * synchronisé, avec des dates, donne un rendez-vous dans son agenda — écrit
 * directement, ou proposé par une invitation, selon la méthode du technicien.
 * Le sens inverse est l'affaire de PluginGlpisyncCalendarPullService.
 *
 * Rien n'est jamais retiré pour cause de chevauchement : deux tâches au même
 * moment donnent deux rendez-vous. Un rendez-vous n'est retiré que si sa tâche
 * est supprimée, n'a plus de dates, ou passe à un autre technicien.
 *
 * Règle commune aux deux sens : un rendez-vous n'est supprimé que là où il a
 * été créé. Celui qui vient de GLPI et qu'on supprime dans l'agenda est recréé ;
 * celui qui vient de l'agenda et qu'on supprime dans GLPI y revient.
 *
 * La table de correspondance (PluginGlpisyncCalendarEventMap) dit où se trouve
 * le rendez-vous de chaque élément : c'est elle, et non l'historique de la file,
 * qui permet de le retirer de l'agenda de l'ancien technicien après une
 * réattribution.
 */
class PluginGlpisyncCalendarSyncService
{
    /** @var (callable(string):PluginGlpisyncCalendarCalendarClient)|null */
    private $client_factory;

    /**
     * @param (callable(string):PluginGlpisyncCalendarCalendarClient)|null $client_factory
     *        connecteur d'un agenda ; null : ceux de la configuration
     */
    public function __construct(?callable $client_factory = null)
    {
        $this->client_factory = $client_factory;
    }

    /**
     * @throws PluginGlpisyncCalendarApiException connexion à cet agenda non renseignée
     */
    private function client(string $provider): PluginGlpisyncCalendarCalendarClient
    {
        return $this->client_factory !== null
            ? ($this->client_factory)($provider)
            : PluginGlpisyncCalendarConfig::getClient($provider);
    }

    /**
     * GLPI a-t-il le droit d'agir par cette méthode ? Une invitation part
     * toujours ; l'écriture directe dépend du sens de synchronisation.
     */
    private function canPush(string $provider): bool
    {
        return $provider === PluginGlpisyncCalendarConstants::PROVIDER_INVITE
            || PluginGlpisyncCalendarConfig::isPushEnabled();
    }

    /**
     * @param array<string,mixed> $queue_row
     * @return array<string,mixed> `status`, `message`, et selon le cas
     *                             `user_id`, `retry_in`, `unreachable`
     */
    public function processQueueItem(array $queue_row): array
    {
        $itemtype = (string) ($queue_row['itemtype'] ?? '');
        $item_id = (int) ($queue_row['items_id'] ?? 0);
        if (
            $item_id <= 0
            || !in_array($itemtype, [TicketTask::class, PlanningExternalEvent::class], true)
        ) {
            return $this->result(PluginGlpisyncCalendarConstants::RESULT_IGNORED, 'Élément non pris en charge.');
        }

        if ((string) ($queue_row['action'] ?? '') === PluginGlpisyncCalendarConstants::ACTION_DELETE) {
            return $this->removeEvents($itemtype, $item_id, null);
        }

        return $this->syncItem($itemtype, $item_id);
    }

    /**
     * Met l'agenda en accord avec l'état ACTUEL de l'élément.
     *
     * L'état est relu en base, pas repris de la file : entre la modification et
     * le passage du cron, la tâche a pu changer encore.
     *
     * @return array<string,mixed>
     */
    private function syncItem(string $itemtype, int $item_id): array
    {
        /** @var TicketTask|PlanningExternalEvent $item */
        $item = new $itemtype();
        if (!$item->getFromDB($item_id)) {
            return $this->removeEvents($itemtype, $item_id, null);
        }

        $user_id = (int) ($item->fields[$item instanceof TicketTask ? 'users_id_tech' : 'users_id'] ?? 0);

        // Événement de planning venu d'un agenda : il a ses propres règles.
        if ($item instanceof PlanningExternalEvent) {
            foreach (PluginGlpisyncCalendarEventMap::forItem($itemtype, $item_id) as $mapping) {
                if ((string) $mapping['origin'] !== PluginGlpisyncCalendarEventMap::ORIGIN_AGENDA) {
                    continue;
                }
                if ((int) $mapping['users_id'] === $user_id) {
                    return $this->pushImported($item, $mapping);
                }
                // Réattribué dans GLPI : la copie devient un événement GLPI ordinaire, le
                // rendez-vous d'origine sera réimporté pour son technicien.
                PluginGlpisyncCalendarEventMap::remove((int) $mapping['id']);
            }
        }

        $provider = $user_id > 0 ? PluginGlpisyncCalendarUserState::getProvider($user_id) : null;

        /*
         * Technicien hors des listes : ce qu'il a déjà dans son agenda n'est pas
         * touché — sortir quelqu'un d'une liste n'efface rien. Seuls les
         * rendez-vous des AUTRES techniciens sont retirés (réattribution).
         */
        if ($user_id > 0 && $provider === null) {
            $cleanup = $this->removeEvents($itemtype, $item_id, $user_id);
            if ($cleanup['status'] !== PluginGlpisyncCalendarConstants::RESULT_SUCCESS) {
                return $cleanup;
            }

            return $this->result(PluginGlpisyncCalendarConstants::RESULT_IGNORED, 'Technicien non synchronisé.', $user_id);
        }

        if ($provider !== null && !$this->canPush($provider)) {
            return $this->result(
                PluginGlpisyncCalendarConstants::RESULT_IGNORED,
                'Sens GLPI → agenda désactivé.',
                $user_id
            );
        }

        $event = $user_id > 0 ? $this->buildEvent($item) : null;
        $reason = $user_id > 0 ? 'Pas de dates planifiées.' : 'Aucun technicien attribué.';

        if ($event === null) {
            // Plus rien à montrer : le rendez-vous éventuel est retiré partout.
            $cleanup = $this->removeEvents($itemtype, $item_id, null);
            if ($cleanup['status'] !== PluginGlpisyncCalendarConstants::RESULT_SUCCESS) {
                return $cleanup;
            }

            return $this->result(PluginGlpisyncCalendarConstants::RESULT_IGNORED, $reason, $user_id);
        }

        /*
         * Le technicien actuel d'abord, l'ancien ensuite : un souci pour retirer
         * le rendez-vous d'un ancien agenda ne doit pas priver le nouveau
         * technicien du sien.
         */
        $pushed = $this->pushEvent($itemtype, $item_id, $user_id, $event);
        if ($pushed['status'] !== PluginGlpisyncCalendarConstants::RESULT_SUCCESS) {
            return $pushed;
        }

        $cleanup = $this->removeEvents($itemtype, $item_id, $user_id);
        if ($cleanup['status'] !== PluginGlpisyncCalendarConstants::RESULT_SUCCESS) {
            return $cleanup;
        }

        return $pushed;
    }

    /**
     * @param array{data:array{subject:string,body_html:string,start:string,end:string},hash:string} $event
     * @return array<string,mixed>
     */
    private function pushEvent(string $itemtype, int $item_id, int $user_id, array $event): array
    {
        $candidates = PluginGlpisyncCalendarUserState::getMailboxes($user_id);
        if (count($candidates) === 0) {
            $message = 'Aucune adresse mail sur la fiche GLPI du technicien.';
            PluginGlpisyncCalendarUserState::markError($user_id, $message);
            return $this->result(PluginGlpisyncCalendarConstants::RESULT_ERROR, $message, $user_id);
        }

        // Chaque technicien a son agenda : Outlook pour les uns, Google Agenda pour les autres.
        $provider = PluginGlpisyncCalendarUserState::getProvider($user_id)
            ?? PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT;
        $mapping = PluginGlpisyncCalendarEventMap::get($itemtype, $item_id, $user_id);

        /*
         * Rendez-vous posé ailleurs que là où il doit être aujourd'hui : l'adresse
         * du technicien a changé, ou il est passé d'un agenda à l'autre.
         * L'ancien est retiré (voir removeMappedEvent), un nouveau est créé.
         */
        if (
            $mapping !== null
            && ((string) $mapping['provider'] !== $provider || !in_array((string) $mapping['mailbox'], $candidates, true))
        ) {
            $failed = $this->removeMappedEvent($mapping);
            if ($failed !== null) {
                return $failed;
            }
            $mapping = null;
        }

        if ($mapping !== null && (string) $mapping['hash'] === $event['hash']) {
            return $this->result(PluginGlpisyncCalendarConstants::RESULT_SUCCESS, 'Déjà à jour.', $user_id);
        }

        try {
            $client = $this->client($provider);
            $event_id = null;
            $mailbox = '';
            if ($mapping !== null) {
                try {
                    $mailbox = (string) $mapping['mailbox'];
                    $event_id = $client->updateEvent($mailbox, (string) $mapping['event_id'], $event['data']);
                } catch (PluginGlpisyncCalendarApiException $e) {
                    // Supprimé dans l'agenda : on le recrée.
                    if ($e->getKind() !== PluginGlpisyncCalendarApiException::EVENT_GONE) {
                        throw $e;
                    }
                }
            }
            if ($event_id === null) {
                [$mailbox, $event_id] = PluginGlpisyncCalendarUserState::tryMailboxes(
                    $user_id,
                    static fn (string $address): string => $client->createEvent($address, $event['data'])
                );
            }
        } catch (PluginGlpisyncCalendarApiException $e) {
            return $this->failure($e, $user_id);
        }

        PluginGlpisyncCalendarEventMap::save(
            $itemtype,
            $item_id,
            $user_id,
            $provider,
            $mailbox,
            $event_id,
            $event['hash'],
            PluginGlpisyncCalendarEventMap::ORIGIN_GLPI
        );
        PluginGlpisyncCalendarUserState::markSynced($user_id);

        return $this->result(PluginGlpisyncCalendarConstants::RESULT_SUCCESS, 'Rendez-vous à jour.', $user_id);
    }

    /**
     * Événement de planning importé d'un agenda, puis modifié dans GLPI.
     *
     * Sens « les deux » : son objet et ses dates sont reportés dans l'agenda —
     * jamais son contenu, qui porte souvent un lien de visioconférence. Sinon
     * l'agenda fait foi, et la copie GLPI sera remise d'aplomb au prochain
     * import.
     *
     * @param array<string,mixed> $mapping
     * @return array<string,mixed>
     */
    private function pushImported(PlanningExternalEvent $item, array $mapping): array
    {
        $user_id = (int) $mapping['users_id'];
        $mapping_id = (int) $mapping['id'];
        $event = PluginGlpisyncCalendarEventData::fromPlanningEvent($item->fields);

        if ($event !== null && PluginGlpisyncCalendarEventData::hash($event) === (string) $mapping['hash']) {
            return $this->result(PluginGlpisyncCalendarConstants::RESULT_SUCCESS, 'Déjà à jour.', $user_id);
        }

        // Rendez-vous privé (seul le créneau est connu de GLPI), ou sens à une seule
        // voie : l'agenda fait foi, la copie GLPI sera remise d'aplomb.
        if (
            $event === null
            || !empty($mapping['private'])
            || PluginGlpisyncCalendarConfig::getDirection() !== PluginGlpisyncCalendarConstants::DIRECTION_BOTH
        ) {
            PluginGlpisyncCalendarEventMap::setHash($mapping_id, '');
            return $this->result(
                PluginGlpisyncCalendarConstants::RESULT_IGNORED,
                'Rendez-vous d’agenda : l’agenda fait foi.',
                $user_id
            );
        }

        try {
            $this->client((string) $mapping['provider'])->updateEventFields(
                (string) $mapping['mailbox'],
                (string) $mapping['event_id'],
                $event
            );
        } catch (PluginGlpisyncCalendarApiException $e) {
            if ($e->getKind() !== PluginGlpisyncCalendarApiException::EVENT_GONE) {
                return $this->failure($e, $user_id);
            }

            // Supprimé entre-temps dans l'agenda, où il a été créé : sa copie GLPI part aussi.
            PluginGlpisyncCalendarEventMap::remove($mapping_id);
            PluginGlpisyncCalendarHookHandler::muted(
                static fn () => $item->delete(['id' => (int) $item->getID()], true)
            );
            return $this->result(PluginGlpisyncCalendarConstants::RESULT_SUCCESS, 'Rendez-vous supprimé dans l’agenda.', $user_id);
        }

        PluginGlpisyncCalendarEventMap::setHash($mapping_id, PluginGlpisyncCalendarEventData::hash($event));
        PluginGlpisyncCalendarUserState::markSynced($user_id);

        return $this->result(PluginGlpisyncCalendarConstants::RESULT_SUCCESS, 'Rendez-vous d’agenda mis à jour.', $user_id);
    }

    /**
     * Retire les rendez-vous de l'élément, sauf celui du technicien à conserver.
     *
     * @param int|null $keep_user_id null : tout retirer (élément supprimé)
     * @return array<string,mixed>
     */
    private function removeEvents(string $itemtype, int $item_id, ?int $keep_user_id): array
    {
        foreach (PluginGlpisyncCalendarEventMap::forItem($itemtype, $item_id) as $mapping) {
            if ($keep_user_id !== null && (int) $mapping['users_id'] === $keep_user_id) {
                continue;
            }

            $failed = $this->removeMappedEvent($mapping);
            if ($failed !== null) {
                return $failed;
            }
        }

        return $this->result(PluginGlpisyncCalendarConstants::RESULT_SUCCESS, 'Agenda à jour.');
    }

    /**
     * Retire un rendez-vous de l'agenda où il a été posé, puis sa ligne de
     * correspondance.
     *
     * Seule la correspondance est oubliée, sans rien retirer de l'agenda :
     *  - si le rendez-vous a été créé dans l'agenda (il sera réimporté) ;
     *  - si le sens GLPI → agenda est désactivé ;
     *  - si la connexion à cet agenda a été retirée de la configuration.
     *
     * @param array<string,mixed> $mapping
     * @return array<string,mixed>|null null : fait ; sinon l'issue à rapporter
     */
    private function removeMappedEvent(array $mapping): ?array
    {
        $client = null;
        if (
            (string) $mapping['origin'] !== PluginGlpisyncCalendarEventMap::ORIGIN_AGENDA
            && $this->canPush((string) $mapping['provider'])
        ) {
            try {
                $client = $this->client((string) $mapping['provider']);
            } catch (PluginGlpisyncCalendarApiException $e) {
                // Connexion à cet agenda non renseignée : plus aucun moyen d'y accéder.
            }
        }

        if ($client !== null) {
            try {
                $client->deleteEvent((string) $mapping['mailbox'], (string) $mapping['event_id']);
            } catch (PluginGlpisyncCalendarApiException $e) {
                // Déjà supprimé dans l'agenda, ou boîte disparue : rien à retirer.
                if (
                    !in_array($e->getKind(), [
                        PluginGlpisyncCalendarApiException::EVENT_GONE,
                        PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND,
                    ], true)
                ) {
                    return $this->failure($e, (int) $mapping['users_id']);
                }
            }
        }

        PluginGlpisyncCalendarEventMap::remove((int) $mapping['id']);

        return null;
    }

    // ======================================================================
    //  Contenu du rendez-vous
    // ======================================================================

    /**
     * Empreinte de ce qui serait envoyé aujourd'hui pour cet élément, ou null
     * s'il n'a pas de dates. Sert au sens retour : après avoir reporté dans GLPI
     * des dates changées dans l'agenda, l'empreinte est remise à jour pour que
     * rien ne soit renvoyé.
     */
    public function currentHash(CommonDBTM $item): ?string
    {
        return $this->buildEvent($item)['hash'] ?? null;
    }

    /**
     * @return array{data:array{subject:string,body_html:string,start:string,end:string},hash:string}|null
     *         null : pas de dates
     */
    private function buildEvent(CommonDBTM $item): ?array
    {
        $period = PluginGlpisyncCalendarEventData::period($item->fields);
        if ($period === null) {
            return null;
        }

        [$subject, $body_html] = $item instanceof TicketTask
            ? $this->describeTask($item)
            : $this->describePlanningEvent($item);

        $data = ['subject' => $subject, 'body_html' => $body_html]
            + PluginGlpisyncCalendarEventData::periodToUtc($period);

        return [
            'data' => $data,
            // Empreinte de ce qui a été envoyé : identique, rien n'est renvoyé.
            'hash' => hash('sha256', (string) json_encode(
                array_values($data),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            )),
        ];
    }

    /**
     * @return array{0:string,1:string} objet, corps HTML
     */
    private function describeTask(TicketTask $task): array
    {
        global $CFG_GLPI;

        $ticket_id = (int) ($task->fields['tickets_id'] ?? 0);
        $title = '';
        $client = '';
        $ticket = new Ticket();
        if ($ticket_id > 0 && $ticket->getFromDB($ticket_id)) {
            $title = trim((string) ($ticket->fields['name'] ?? ''));
            $entity = new Entity();
            if ($entity->getFromDB((int) ($ticket->fields['entities_id'] ?? 0))) {
                $client = trim((string) ($entity->fields['name'] ?? ''));
            }
        }
        if ($title === '') {
            $title = 'Sans titre';
        }

        $lines = [];
        if ($client !== '') {
            $lines[] = '<p><b>Client :</b> ' . $this->escape($client) . '</p>';
        }
        $lines[] = '<p><b>Ticket n° ' . $ticket_id . ' :</b> ' . $this->escape($title) . '</p>';

        $description = $this->toPlainText((string) ($task->fields['content'] ?? ''));
        if ($description !== '') {
            $lines[] = '<p>' . nl2br($this->escape($description), false) . '</p>';
        }

        /*
         * Lien de signature : le lien mobile du plugin RP, celui du QR code des
         * rapports. La page d'arrivée exige une session GLPI et le droit de voir
         * le ticket, puis propose le rapport, et les bons de livraison du plugin
         * Gestion s'il y en a — un seul lien couvre donc les deux cas.
         */
        $signature_url = $this->getSignatureUrl($ticket_id);
        if ($signature_url !== '') {
            $lines[] = '<p><a href="' . $this->escape($signature_url) . '"><b>'
                . 'Faire signer le rapport et les bons de livraison</b></a></p>';
        }

        $base_url = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        if ($base_url !== '' && $ticket_id > 0) {
            $lines[] = '<p><a href="' . $this->escape($base_url . '/front/ticket.form.php?id=' . $ticket_id) . '">'
                . 'Ouvrir le ticket dans GLPI</a></p>';
        }

        return [
            PluginGlpisyncCalendarConstants::SUBJECT_PREFIX . sprintf('Ticket %d - %s', $ticket_id, $title),
            implode("\n", $lines),
        ];
    }

    /**
     * @return array{0:string,1:string} objet, corps HTML
     */
    private function describePlanningEvent(CommonDBTM $planning): array
    {
        global $CFG_GLPI;

        $name = trim((string) ($planning->fields['name'] ?? ''));
        if ($name === '') {
            $name = 'Événement de planning';
        }

        $lines = [];
        $description = $this->toPlainText((string) ($planning->fields['text'] ?? ''));
        if ($description !== '') {
            $lines[] = '<p>' . nl2br($this->escape($description), false) . '</p>';
        }

        $base_url = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        if ($base_url !== '') {
            $lines[] = '<p><a href="' . $this->escape($base_url . '/front/planning.php') . '">'
                . 'Ouvrir le planning GLPI</a></p>';
        }

        return [PluginGlpisyncCalendarConstants::SUBJECT_PREFIX . $name, implode("\n", $lines)];
    }

    /**
     * Lien mobile du plugin RP pour ce ticket, ou '' si RP n'est pas là.
     *
     * Le plugin RP n'est pas une dépendance : absent ou inactif, le rendez-vous
     * ne porte que le lien du ticket.
     */
    private function getSignatureUrl(int $ticket_id): string
    {
        if ($ticket_id <= 0 || !Plugin::isPluginActive('rp')) {
            return '';
        }

        try {
            if (!class_exists('PluginRpQrcode') || !method_exists('PluginRpQrcode', 'getTicketUrl')) {
                return '';
            }
            $url = (string) PluginRpQrcode::getTicketUrl($ticket_id);
        } catch (Throwable $e) {
            return '';
        }

        // Sans URL de base configurée dans GLPI, RP renvoie un chemin relatif :
        // inutilisable depuis un agenda.
        return preg_match('#^https?://#i', $url) === 1 ? $url : '';
    }

    private function toPlainText(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        try {
            $text = RichText::getTextFromHtml($html, true, true, false, true);
        } catch (Throwable $e) {
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", str_replace(["\r\n", "\r"], "\n", $text)));
        if (mb_strlen($text) > 4000) {
            $text = mb_substr($text, 0, 4000) . '…';
        }

        return $text;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // ======================================================================
    //  Issues
    // ======================================================================

    /**
     * @return array<string,mixed>
     */
    private function result(string $status, string $message, ?int $user_id = null): array
    {
        $result = ['status' => $status, 'message' => $message];
        if ($user_id !== null && $user_id > 0) {
            $result['user_id'] = $user_id;
        }

        return $result;
    }

    /**
     * Traduit un échec du fournisseur en issue pour la file.
     *
     * @return array<string,mixed>
     */
    private function failure(PluginGlpisyncCalendarApiException $e, int $user_id): array
    {
        $message = $e->getMessage();

        switch ($e->getKind()) {
            // Injoignable, en panne ou qui demande de ralentir : on attend, et le
            // passage s'arrête là (chaque appel suivant attendrait à son tour).
            case PluginGlpisyncCalendarApiException::UNREACHABLE:
                return $this->result(PluginGlpisyncCalendarConstants::RESULT_DEFERRED, $message, $user_id) + [
                    'retry_in'    => PluginGlpisyncCalendarConstants::RETRY_UNAVAILABLE,
                    'unreachable' => true,
                ];

            // Connexion à corriger dans la configuration : tout repart ensuite.
            case PluginGlpisyncCalendarApiException::CONFIG:
                PluginGlpisyncCalendarLogger::logOnce('error', $message);
                return $this->result(PluginGlpisyncCalendarConstants::RESULT_DEFERRED, $message, $user_id)
                    + ['retry_in' => PluginGlpisyncCalendarConstants::RETRY_UNAVAILABLE];

            // Accès refusé : cela se règle chez le fournisseur, et tout repart ensuite.
            case PluginGlpisyncCalendarApiException::DENIED:
                PluginGlpisyncCalendarUserState::markError($user_id, $message);
                PluginGlpisyncCalendarLogger::logOnce('error', $message, $user_id);
                return $this->result(PluginGlpisyncCalendarConstants::RESULT_DEFERRED, $message, $user_id)
                    + ['retry_in' => PluginGlpisyncCalendarConstants::RETRY_DENIED];

            // Refus propre à cet élément ou à ce technicien.
            default:
                PluginGlpisyncCalendarUserState::markError($user_id, $message);
                return $this->result(PluginGlpisyncCalendarConstants::RESULT_ERROR, $message, $user_id);
        }
    }
}
