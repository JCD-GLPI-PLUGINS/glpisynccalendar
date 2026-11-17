<?php

/**
 * Techniciens synchronisés : une ligne par technicien, avec sa méthode
 * (Outlook, Google Agenda ou invitation par e-mail), l'adresse qui répond, la
 * date de son dernier envoi et sa dernière erreur.
 *
 * La présence de la ligne EST l'autorisation ; le reste est informatif. Aucune
 * décision de synchronisation ne dépend de l'erreur notée : un technicien en
 * erreur est retenté comme les autres, sans qu'il faille le « réinitialiser ».
 */
class PluginGlpisyncCalendarUserState
{
    /** @var array<int,array<string,mixed>|null> */
    private static array $cache = [];

    /**
     * @return array<string,mixed>|null null : technicien non synchronisé
     */
    public static function get(int $user_id): ?array
    {
        global $DB;

        if ($user_id <= 0 || !PluginGlpisyncCalendarConfig::isInstalled()) {
            return null;
        }
        if (array_key_exists($user_id, self::$cache)) {
            return self::$cache[$user_id];
        }

        $found = null;
        $iterator = $DB->request([
            'FROM'  => PluginGlpisyncCalendarConstants::TABLE_USERS,
            'WHERE' => ['users_id' => $user_id],
            'LIMIT' => 1,
        ]);
        foreach ($iterator as $row) {
            $found = $row;
        }

        return self::$cache[$user_id] = $found;
    }

    public static function isSynchronized(int $user_id): bool
    {
        return self::get($user_id) !== null;
    }

    /**
     * Agenda du technicien, ou null s'il n'est pas synchronisé.
     */
    public static function getProvider(int $user_id): ?string
    {
        $row = self::get($user_id);
        if ($row === null) {
            return null;
        }

        return self::normalize((string) ($row['provider'] ?? ''));
    }

    private static function normalize(string $provider): string
    {
        return in_array($provider, [
            PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE,
            PluginGlpisyncCalendarConstants::PROVIDER_INVITE,
        ], true) ? $provider : PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT;
    }

    /**
     * @return array<int,string> technicien => agenda
     */
    public static function getAll(): array
    {
        global $DB;

        if (!PluginGlpisyncCalendarConfig::isInstalled()) {
            return [];
        }

        $users = [];
        $iterator = $DB->request([
            'SELECT' => ['users_id', 'provider'],
            'FROM'   => PluginGlpisyncCalendarConstants::TABLE_USERS,
            'ORDER'  => ['users_id ASC'],
        ]);
        foreach ($iterator as $row) {
            $users[(int) $row['users_id']] = self::normalize((string) $row['provider']);
        }

        return $users;
    }

    /**
     * @return int[]
     */
    public static function getIds(string $provider): array
    {
        return array_keys(self::getAll(), $provider, true);
    }

    /**
     * Remplace la liste des techniciens synchronisés.
     *
     * @param array<int,string> $users technicien => agenda
     * @return int[] techniciens ajoutés, ou passés d'un agenda à l'autre
     */
    public static function setAll(array $users): array
    {
        global $DB;

        $current = self::getAll();
        $changed = [];

        foreach ($users as $user_id => $provider) {
            if (!isset($current[$user_id])) {
                $DB->insert(PluginGlpisyncCalendarConstants::TABLE_USERS, [
                    'users_id'      => (int) $user_id,
                    'provider'      => $provider,
                    'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                ]);
                $changed[] = (int) $user_id;
            } elseif ($current[$user_id] !== $provider) {
                // Changement d'agenda : l'état de l'ancien n'a plus de sens.
                $DB->update(
                    PluginGlpisyncCalendarConstants::TABLE_USERS,
                    ['provider' => $provider, 'mailbox' => null, 'last_sync_at' => null, 'last_error' => null],
                    ['users_id' => (int) $user_id]
                );
                $changed[] = (int) $user_id;
            }
        }

        $removed = array_values(array_diff(array_keys($current), array_keys($users)));
        if (count($removed) > 0) {
            $DB->delete(PluginGlpisyncCalendarConstants::TABLE_USERS, ['users_id' => $removed]);
        }

        self::$cache = [];

        return $changed;
    }

    /**
     * Adresses sous lesquelles l'agenda du technicien peut répondre, la plus
     * probable d'abord : celle qui a marché la dernière fois, puis son adresse
     * mail GLPI, puis son identifiant GLPI s'il a la forme d'une adresse.
     *
     * Microsoft ne garantit que l'identifiant de connexion (UPN) ; il diffère
     * parfois de l'adresse mail, et c'est alors l'identifiant GLPI — repris du
     * SSO — qui est le bon.
     *
     * @return string[]
     */
    public static function getMailboxes(int $user_id): array
    {
        $candidates = PluginGlpisyncCalendarConfig::getUserAddresses($user_id);
        $known = trim((string) (self::get($user_id)['mailbox'] ?? ''));

        if ($known !== '' && in_array($known, $candidates, true)) {
            $candidates = array_values(array_unique(array_merge([$known], $candidates)));
        }

        return $candidates;
    }

    /**
     * Exécute un appel à l'agenda du technicien en essayant ses adresses l'une
     * après l'autre tant que le fournisseur répond « boîte introuvable ».
     *
     * @template T
     * @param callable(string):T $call reçoit l'adresse à essayer
     * @return array{0:string,1:T} adresse retenue, résultat de l'appel
     * @throws PluginGlpisyncCalendarApiException
     */
    public static function tryMailboxes(int $user_id, callable $call): array
    {
        $candidates = self::getMailboxes($user_id);
        if (count($candidates) === 0) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND,
                'Aucune adresse mail sur la fiche GLPI du technicien.'
            );
        }

        $last = null;
        foreach ($candidates as $mailbox) {
            try {
                $result = $call($mailbox);
            } catch (PluginGlpisyncCalendarApiException $e) {
                if ($e->getKind() !== PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND) {
                    throw $e;
                }
                $last = $e;
                continue;
            }

            self::rememberMailbox($user_id, $mailbox);
            return [$mailbox, $result];
        }

        throw $last;
    }

    private static function rememberMailbox(int $user_id, string $mailbox): void
    {
        if ((string) (self::get($user_id)['mailbox'] ?? '') !== $mailbox) {
            self::save($user_id, ['mailbox' => $mailbox]);
        }
    }

    public static function markSynced(int $user_id): void
    {
        self::save($user_id, [
            'last_sync_at' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'last_error'   => null,
        ]);
    }

    public static function markError(int $user_id, string $message): void
    {
        self::save($user_id, ['last_error' => $message]);
    }

    /**
     * Sans effet pour un technicien qui n'est pas (ou plus) synchronisé : il n'a
     * pas de ligne dans le suivi.
     *
     * @param array<string,mixed> $values
     */
    private static function save(int $user_id, array $values): void
    {
        global $DB;

        if (self::get($user_id) === null) {
            return;
        }

        $DB->update(PluginGlpisyncCalendarConstants::TABLE_USERS, $values, ['users_id' => $user_id]);
        unset(self::$cache[$user_id]);
    }
}
