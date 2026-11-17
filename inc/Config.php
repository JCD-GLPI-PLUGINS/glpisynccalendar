<?php

/**
 * Configuration du plugin : onglet « GLPI Sync Calendar » de la configuration
 * générale de GLPI.
 *
 * La page est en trois parties :
 *  1. ce qui est synchronisé — sens de synchronisation, rendez-vous privés ;
 *  2. comment GLPI atteint l'agenda — trois méthodes, utilisables ensemble, avec
 *     pour chacune sa connexion et ses techniciens : écriture directe dans
 *     Outlook (Microsoft 365), dans Google Agenda (Google Workspace), ou
 *     invitation par e-mail sans aucun accès aux agendas ;
 *  3. le suivi.
 *
 * Qui a le droit d'écrire dans quel agenda se règle chez le fournisseur (Entra,
 * console d'administration Google), pas ici.
 */
class PluginGlpisyncCalendarConfig extends CommonDBTM
{
    public const FORCETAB = 'PluginGlpisyncCalendarConfig$1';

    private const SOURCE_OWN      = 'own';
    private const SOURCE_OAUTHSSO = 'oauthsso:';
    private const OAUTHSSO_TABLE  = 'glpi_plugin_oauthsso_applications';
    private const KEYS            = ['direction', 'private_events', 'ms_source', 'tenant_id', 'client_id', 'client_secret', 'google_key'];
    private const KEY_PULL_CURSOR = 'pull_cursor';

    private const DIRECTIONS = [
        PluginGlpisyncCalendarConstants::DIRECTION_PUSH => 'GLPI → agenda',
        PluginGlpisyncCalendarConstants::DIRECTION_PULL => 'Agenda → GLPI',
        PluginGlpisyncCalendarConstants::DIRECTION_BOTH => 'Les deux sens',
    ];

    private const PRIVATE_MODES = [
        PluginGlpisyncCalendarConstants::PRIVATE_BUSY => 'Occupé — créneau visible, contenu masqué',
        PluginGlpisyncCalendarConstants::PRIVATE_SKIP => 'Ne pas importer',
        PluginGlpisyncCalendarConstants::PRIVATE_FULL => 'Tout importer, contenu compris',
    ];

    /** Colonnes apparues après la première version des tables : table => [colonne => définition]. */
    private const ADDED_COLUMNS = [
        PluginGlpisyncCalendarConstants::TABLE_USERS => [
            'provider' => "varchar(20) NOT NULL DEFAULT 'microsoft' AFTER `users_id`",
            'mailbox'  => "varchar(255) DEFAULT NULL AFTER `provider`",
        ],
        PluginGlpisyncCalendarConstants::TABLE_EVENTS => [
            'origin'  => "varchar(3) NOT NULL DEFAULT 'out' AFTER `hash`",
            'private' => "tinyint NOT NULL DEFAULT '0' AFTER `origin`",
        ],
    ];

    private const PROVIDERS = [
        PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT => 'Outlook',
        PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE    => 'Google Agenda',
        PluginGlpisyncCalendarConstants::PROVIDER_INVITE    => 'Invitation',
    ];

    private static ?bool $installed = null;

    /** @var array<string,string>|null réglages, secrets déchiffrés */
    private static ?array $values = null;

    /** @var array<string,PluginGlpisyncCalendarCalendarClient> */
    private static array $clients = [];

    /** @var array<int,string[]> */
    private static array $mailbox_cache = [];

    public static function getTypeName($nb = 0)
    {
        return 'GLPI Sync Calendar';
    }

    public static function getIcon()
    {
        return 'ti ti-calendar-repeat';
    }

    public static function getConfigTabUrl(): string
    {
        global $CFG_GLPI;

        return rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/')
            . '/front/config.form.php?forcetab=' . urlencode(self::FORCETAB);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Config || !self::canAdmin()) {
            return '';
        }

        // Icône devant le nom de l'onglet, comme pour les autres plugins.
        return self::createTabEntry(self::getTypeName(), 0, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!$item instanceof Config || !self::canAdmin()) {
            return false;
        }

        self::renderConfigForm();
        return true;
    }

    public static function canAdmin(): bool
    {
        return (bool) Session::haveRight('config', UPDATE);
    }

    public static function getProviderLabel(string $provider): string
    {
        return self::PROVIDERS[$provider] ?? self::PROVIDERS[PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT];
    }

    // ======================================================================
    //  Sens de synchronisation
    // ======================================================================

    public static function getDirection(): string
    {
        $direction = self::getValues()['direction'];

        return isset(self::DIRECTIONS[$direction]) ? $direction : PluginGlpisyncCalendarConstants::DIRECTION_PUSH;
    }

    /**
     * Sort des rendez-vous que le technicien a marqués privés, quand GLPI lit
     * son agenda. Par défaut : seul le créneau est repris.
     */
    public static function getPrivateMode(): string
    {
        $mode = self::getValues()['private_events'];

        return isset(self::PRIVATE_MODES[$mode]) ? $mode : PluginGlpisyncCalendarConstants::PRIVATE_BUSY;
    }

    /** GLPI écrit-il dans les agendas ? */
    public static function isPushEnabled(): bool
    {
        return self::getDirection() !== PluginGlpisyncCalendarConstants::DIRECTION_PULL;
    }

    /** GLPI lit-il les agendas ? */
    public static function isPullEnabled(): bool
    {
        return self::getDirection() !== PluginGlpisyncCalendarConstants::DIRECTION_PUSH;
    }

    /**
     * Dernier technicien dont l'agenda a été lu quand le temps a manqué pour
     * les lire tous ; 0 quand le passage est allé au bout.
     */
    public static function getPullCursor(): int
    {
        $stored = Config::getConfigurationValues(
            PluginGlpisyncCalendarConstants::CONFIG_CONTEXT,
            [self::KEY_PULL_CURSOR]
        );

        return (int) ($stored[self::KEY_PULL_CURSOR] ?? 0);
    }

    public static function setPullCursor(int $user_id): void
    {
        // Écrit seulement s'il change : chaque écriture de réglage est tracée par GLPI.
        if (self::getPullCursor() !== $user_id) {
            Config::setConfigurationValues(
                PluginGlpisyncCalendarConstants::CONFIG_CONTEXT,
                [self::KEY_PULL_CURSOR => (string) $user_id]
            );
        }
    }

    // ======================================================================
    //  Base du plugin
    // ======================================================================

    /**
     * Les tables du plugin sont-elles en place ?
     *
     * Sinon le plugin ne fait rien, plutôt que d'échouer à chaque tâche
     * enregistrée et à chaque passage du cron.
     *
     * Les colonnes apparues depuis l'installation sont ajoutées ici, à la
     * première utilisation : pas besoin de désinstaller le plugin — et de perdre
     * ses réglages — pour une colonne de plus, et aucune tâche n'est manquée en
     * attendant.
     */
    public static function isInstalled(): bool
    {
        if (self::$installed === null) {
            self::$installed = self::hasTables() && self::addMissingColumns();
        }

        return self::$installed;
    }

    /**
     * @return array<int,array{0:string,1:string,2:string}> table, colonne, définition
     */
    private static function getMissingColumns(): array
    {
        global $DB;

        $missing = [];
        foreach (self::ADDED_COLUMNS as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (!$DB->fieldExists($table, $column, false)) {
                    $missing[] = [$table, $column, $definition];
                }
            }
        }

        return $missing;
    }

    private static function hasTables(): bool
    {
        global $DB;

        return $DB->tableExists(PluginGlpisyncCalendarConstants::TABLE_QUEUE)
            && $DB->tableExists(PluginGlpisyncCalendarConstants::TABLE_USERS)
            && $DB->tableExists(PluginGlpisyncCalendarConstants::TABLE_EVENTS)
            && $DB->tableExists(PluginGlpisyncCalendarConstants::TABLE_LOGS);
    }

    /**
     * @return bool faux si une colonne n'a pas pu être ajoutée
     */
    private static function addMissingColumns(): bool
    {
        global $DB;

        try {
            foreach (self::getMissingColumns() as [$table, $column, $definition]) {
                $DB->doQuery(sprintf('ALTER TABLE `%s` ADD `%s` %s', $table, $column, $definition));
            }
        } catch (Throwable $e) {
            Toolbox::logInFile('glpisynccalendar', 'Mise à jour de la base impossible : ' . $e->getMessage() . "\n");
            return false;
        }

        return true;
    }

    // ======================================================================
    //  Réglages
    // ======================================================================

    /**
     * @return array<string,string>
     */
    private static function getValues(): array
    {
        if (self::$values !== null) {
            return self::$values;
        }

        $stored = Config::getConfigurationValues(PluginGlpisyncCalendarConstants::CONFIG_CONTEXT, self::KEYS);

        $values = [];
        foreach (self::KEYS as $key) {
            $value = trim((string) ($stored[$key] ?? ''));
            if ($value !== '' && in_array($key, PluginGlpisyncCalendarConstants::SECURED_CONFIGS, true)) {
                try {
                    $value = trim((string) (new GLPIKey())->decrypt($value));
                } catch (Throwable $e) {
                    $value = '';
                }
            }
            $values[$key] = $value;
        }

        return self::$values = $values;
    }

    /**
     * Applications Microsoft/Azure actives d'OAuthSSO, la plus récente d'abord.
     *
     * @return array<int, array<string,mixed>>
     */
    private static function getOauthssoApplications(): array
    {
        global $DB;

        if (
            !Plugin::isPluginActive('oauthsso')
            || !$DB->tableExists(self::OAUTHSSO_TABLE)
            || !$DB->fieldExists(self::OAUTHSSO_TABLE, 'provider')
            || !$DB->fieldExists(self::OAUTHSSO_TABLE, 'client_id')
        ) {
            return [];
        }

        $criteria = [
            'FROM'  => self::OAUTHSSO_TABLE,
            'ORDER' => ['id DESC'],
        ];
        if ($DB->fieldExists(self::OAUTHSSO_TABLE, 'is_active')) {
            $criteria['WHERE'] = ['is_active' => 1];
        }

        $rows = [];
        foreach ($DB->request($criteria) as $row) {
            $provider = strtolower((string) ($row['provider'] ?? ''));
            if (!str_contains($provider, 'azure') && !str_contains($provider, 'microsoft')) {
                continue;
            }
            if (trim((string) ($row['client_id'] ?? '')) === '') {
                continue;
            }
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * Application Entra utilisée : `own` (dédiée, saisie ici) ou `oauthsso:<id>`.
     *
     * Jamais choisie : celle d'OAuthSSO s'il y en a une et que rien n'a été
     * saisi ici — le plugin marche alors sans aucune saisie.
     */
    private static function getMicrosoftSource(): string
    {
        $values = self::getValues();
        if ($values['ms_source'] !== '') {
            return $values['ms_source'];
        }

        $applications = self::getOauthssoApplications();
        $nothing_typed = $values['tenant_id'] === '' && $values['client_id'] === '' && $values['client_secret'] === '';
        if ($nothing_typed && count($applications) > 0) {
            return self::SOURCE_OAUTHSSO . array_key_first($applications);
        }

        return self::SOURCE_OWN;
    }

    /**
     * Identifiants de l'application Entra retenue (champs vides s'il en manque).
     *
     * @return array{tenant_id:string,client_id:string,client_secret:string}
     */
    public static function getConnectionSettings(): array
    {
        $values = self::getValues();
        $source = self::getMicrosoftSource();

        if ($source === self::SOURCE_OWN) {
            return [
                'tenant_id'     => $values['tenant_id'],
                'client_id'     => $values['client_id'],
                'client_secret' => $values['client_secret'],
            ];
        }

        $row = self::getOauthssoApplications()[(int) substr($source, strlen(self::SOURCE_OAUTHSSO))] ?? null;
        if ($row === null) {
            return ['tenant_id' => '', 'client_id' => '', 'client_secret' => ''];
        }

        $secret = trim((string) ($row['client_secret'] ?? ''));
        if ($secret !== '') {
            try {
                $secret = trim((string) (new GLPIKey())->decrypt($secret));
            } catch (Throwable $e) {
                $secret = '';
            }
        }

        return [
            'tenant_id'     => trim((string) ($row['tenant_id'] ?? '')),
            'client_id'     => trim((string) $row['client_id']),
            'client_secret' => $secret,
        ];
    }

    /**
     * Contenu du fichier JSON du compte de service Google, ou [] s'il manque.
     *
     * @return array<string,mixed>
     */
    public static function getGoogleKey(): array
    {
        $key = json_decode(self::getValues()['google_key'], true);

        return is_array($key) ? $key : [];
    }

    /**
     * Ce qui empêche d'utiliser cette méthode, ou null si elle est prête.
     */
    public static function getBlockingError(string $provider): ?string
    {
        if (!self::isInstalled()) {
            return 'La base du plugin n’est pas en place : réinstallez-le (Configuration > Plugins).';
        }

        if ($provider === PluginGlpisyncCalendarConstants::PROVIDER_INVITE) {
            try {
                PluginGlpisyncCalendarInviteClient::getSender();
            } catch (PluginGlpisyncCalendarApiException $e) {
                return $e->getMessage();
            }
            return null;
        }

        if ($provider === PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE) {
            $key = self::getGoogleKey();
            if (empty($key['client_email']) || empty($key['private_key'])) {
                return 'Google Agenda : la clé du compte de service n’est pas renseignée.';
            }
            return null;
        }

        $from_oauthsso = self::getMicrosoftSource() !== self::SOURCE_OWN;
        $where = $from_oauthsso ? 'dans l’application d’OAuthSSO' : 'dans la configuration du plugin';
        $settings = self::getConnectionSettings();

        if ($settings['client_id'] === '') {
            return $from_oauthsso
                ? 'Outlook : l’application d’OAuthSSO choisie n’existe plus ou n’est plus active.'
                : 'Outlook : l’application Microsoft n’est pas renseignée (locataire, application, secret).';
        }
        if (
            $settings['tenant_id'] === ''
            || in_array(strtolower($settings['tenant_id']), ['common', 'organizations', 'consumers'], true)
        ) {
            return 'Outlook : l’identifiant de votre locataire Microsoft (Tenant ID) manque ' . $where
                . ' ; il faut celui de votre organisation, pas « common ».';
        }
        if ($settings['client_secret'] === '') {
            return 'Outlook : le secret client Microsoft manque ou est illisible ' . $where . '.';
        }

        return null;
    }

    /**
     * Connecteur d'une méthode : Outlook, Google Agenda ou invitation.
     *
     * @throws PluginGlpisyncCalendarApiException connexion non renseignée
     */
    public static function getClient(string $provider): PluginGlpisyncCalendarCalendarClient
    {
        if (isset(self::$clients[$provider])) {
            return self::$clients[$provider];
        }

        $error = self::getBlockingError($provider);
        if ($error !== null) {
            throw new PluginGlpisyncCalendarApiException(PluginGlpisyncCalendarApiException::CONFIG, $error);
        }

        return self::$clients[$provider] = match ($provider) {
            PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE => new PluginGlpisyncCalendarGoogleClient(self::getGoogleKey()),
            PluginGlpisyncCalendarConstants::PROVIDER_INVITE => new PluginGlpisyncCalendarInviteClient(),
            default => new PluginGlpisyncCalendarGraphClient(self::getConnectionSettings()),
        };
    }

    // ======================================================================
    //  Techniciens
    // ======================================================================

    /**
     * Adresses GLPI du technicien : son adresse mail par défaut, puis son
     * identifiant s'il a la forme d'une adresse (c'est l'identifiant de
     * connexion repris du SSO, parfois différent de l'adresse mail).
     *
     * @return string[]
     */
    public static function getUserAddresses(int $user_id): array
    {
        if ($user_id <= 0) {
            return [];
        }
        if (isset(self::$mailbox_cache[$user_id])) {
            return self::$mailbox_cache[$user_id];
        }

        $addresses = [];
        $email = trim((string) UserEmail::getDefaultForUser($user_id));
        if ($email !== '') {
            $addresses[] = $email;
        }

        $user = new User();
        if ($user->getFromDB($user_id)) {
            $login = trim((string) ($user->fields['name'] ?? ''));
            if ($login !== '' && filter_var($login, FILTER_VALIDATE_EMAIL) && strcasecmp($login, $email) !== 0) {
                $addresses[] = $login;
            }
        }

        return self::$mailbox_cache[$user_id] = $addresses;
    }

    /**
     * Adresse de l'agenda du technicien, pour l'affichage : celle qui a répondu
     * la dernière fois, sinon la première à essayer.
     */
    public static function getUserMailbox(int $user_id): string
    {
        return PluginGlpisyncCalendarUserState::getMailboxes($user_id)[0] ?? '';
    }

    public static function getUserStatus(int $user_id): string
    {
        if (self::getUserMailbox($user_id) === '') {
            return PluginGlpisyncCalendarConstants::STATUS_NO_MAILBOX;
        }

        $state = PluginGlpisyncCalendarUserState::get($user_id);
        if ($state !== null && trim((string) ($state['last_error'] ?? '')) !== '') {
            return PluginGlpisyncCalendarConstants::STATUS_ERROR;
        }

        return $state !== null && !empty($state['last_sync_at'])
            ? PluginGlpisyncCalendarConstants::STATUS_OK
            : PluginGlpisyncCalendarConstants::STATUS_WAITING;
    }

    private static function getStatusLabel(string $status): string
    {
        return match ($status) {
            PluginGlpisyncCalendarConstants::STATUS_OK         => 'Synchronisé',
            PluginGlpisyncCalendarConstants::STATUS_ERROR      => 'Erreur',
            PluginGlpisyncCalendarConstants::STATUS_NO_MAILBOX => 'Adresse mail manquante',
            default                                            => 'Aucune tâche envoyée pour l’instant',
        };
    }

    private static function getStatusBadgeClass(string $status): string
    {
        return match ($status) {
            PluginGlpisyncCalendarConstants::STATUS_OK => 'bg-green text-white',
            PluginGlpisyncCalendarConstants::STATUS_ERROR,
            PluginGlpisyncCalendarConstants::STATUS_NO_MAILBOX => 'bg-red text-white',
            default => 'bg-secondary text-white',
        };
    }

    /**
     * Utilisateurs actifs proposés dans les listes, avec leur adresse mail :
     * on peut ainsi chercher quelqu'un par son nom ou par son adresse.
     *
     * @return array<int,string>
     */
    private static function getUsersForSelector(): array
    {
        global $DB;

        $emails = [];
        foreach ($DB->request(['SELECT' => ['users_id', 'email'], 'FROM' => 'glpi_useremails', 'WHERE' => ['is_default' => 1]]) as $row) {
            $emails[(int) $row['users_id']] = trim((string) $row['email']);
        }

        $users = [];
        $iterator = $DB->request([
            'SELECT' => ['id', 'name', 'realname', 'firstname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['is_deleted' => 0, 'is_active' => 1],
            'ORDER'  => ['realname ASC', 'firstname ASC', 'name ASC'],
        ]);
        foreach ($iterator as $row) {
            $id = (int) $row['id'];
            $label = (string) formatUserName($id, (string) $row['name'], (string) $row['realname'], (string) $row['firstname']);

            // Adresse par défaut, sinon l'identifiant s'il a la forme d'une adresse.
            $email = $emails[$id] ?? '';
            if ($email === '' && filter_var((string) $row['name'], FILTER_VALIDATE_EMAIL)) {
                $email = (string) $row['name'];
            }
            if ($email !== '' && stripos($label, $email) === false) {
                $label .= ' — ' . $email;
            }
            $users[$id] = $label;
        }

        // Un technicien désactivé depuis reste visible, pour pouvoir le décocher.
        foreach (array_keys(PluginGlpisyncCalendarUserState::getAll()) as $user_id) {
            if (!isset($users[$user_id])) {
                $users[$user_id] = getUserName($user_id) . ' (inactif)';
            }
        }

        return $users;
    }

    // ======================================================================
    //  Enregistrement
    // ======================================================================

    /**
     * @return string[] ce qui n'a pas pu être enregistré tel quel
     */
    public static function saveConfiguration(array $input): array
    {
        if (!self::isInstalled()) {
            return ['La base du plugin n’est pas en place : réinstallez-le (Configuration > Plugins).'];
        }

        $errors = [];
        $direction = (string) ($input['direction'] ?? '');
        $private = (string) ($input['private_events'] ?? '');
        $values = [
            'direction' => isset(self::DIRECTIONS[$direction])
                ? $direction
                : PluginGlpisyncCalendarConstants::DIRECTION_PUSH,
            'private_events' => isset(self::PRIVATE_MODES[$private])
                ? $private
                : PluginGlpisyncCalendarConstants::PRIVATE_BUSY,
            'tenant_id' => trim((string) ($input['tenant_id'] ?? '')),
            'client_id' => trim((string) ($input['client_id'] ?? '')),
        ];

        $source = (string) ($input['ms_source'] ?? self::SOURCE_OWN);
        if (
            $source !== self::SOURCE_OWN
            && !isset(self::getOauthssoApplications()[(int) substr($source, strlen(self::SOURCE_OAUTHSSO))])
        ) {
            $source = self::SOURCE_OWN;
        }
        $values['ms_source'] = $source;

        // Un secret laissé vide est CONSERVÉ : le formulaire ne le réaffiche jamais.
        $secret = trim((string) ($input['client_secret'] ?? ''));
        if ($secret !== '') {
            $values['client_secret'] = $secret;
        }

        $google_key = trim((string) ($input['google_key'] ?? ''));
        if ($google_key !== '') {
            $decoded = json_decode($google_key, true);
            if (
                !is_array($decoded)
                || empty($decoded['client_email'])
                || empty($decoded['private_key'])
                || ($decoded['type'] ?? '') !== 'service_account'
            ) {
                $errors[] = 'La clé Google n’a pas été enregistrée : collez le contenu entier du fichier JSON '
                    . 'du compte de service (type « service_account »).';
            } else {
                $values['google_key'] = $google_key;
            }
        }

        Config::setConfigurationValues(PluginGlpisyncCalendarConstants::CONFIG_CONTEXT, $values);
        self::$values = null;
        self::$clients = [];

        // Un technicien n'a qu'une méthode : coché dans plusieurs listes, la première l'emporte
        // (Outlook, puis Google Agenda, puis invitation).
        $users = [];
        $twice = [];
        foreach (array_keys(self::PROVIDERS) as $provider) {
            $selected = $input['users_' . $provider] ?? [];
            foreach (is_array($selected) ? $selected : [$selected] as $raw_id) {
                $id = (int) $raw_id;
                if ($id <= 0) {
                    continue;
                }
                if (isset($users[$id])) {
                    $twice[] = getUserName($id);
                    continue;
                }
                $users[$id] = $provider;
            }
        }
        if (count($twice) > 0) {
            $errors[] = 'Sélectionné dans plusieurs listes, gardé dans la première seulement : '
                . implode(', ', array_unique($twice)) . '.';
        }

        // Un technicien ajouté, ou passé d'un agenda à l'autre, reçoit tout de
        // suite ses tâches à venir : sans cela, elles n'arriveraient qu'à leur
        // prochaine modification.
        $queue = new PluginGlpisyncCalendarQueueRepository();
        foreach (PluginGlpisyncCalendarUserState::setAll($users) as $user_id) {
            $queue->enqueueUpcomingForUser((int) $user_id);
        }

        return $errors;
    }

    // ======================================================================
    //  Affichage
    // ======================================================================

    public static function renderConfigForm(): void
    {
        if (!self::canAdmin()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }

        if (!self::isInstalled()) {
            echo "<div class='alert alert-warning'>La base du plugin n’est pas en place : désinstallez-le puis "
                . "réinstallez-le (Configuration &gt; Plugins).</div>";
            return;
        }

        $web = plugin_glpisynccalendar_get_web_dir();
        $values = self::getValues();
        $source = self::getMicrosoftSource();
        $applications = self::getOauthssoApplications();
        $google_key = self::getGoogleKey();
        $all_users = self::getUsersForSelector();
        $synchronized = PluginGlpisyncCalendarUserState::getAll();

        $MICROSOFT = PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT;
        $GOOGLE = PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE;
        $INVITE = PluginGlpisyncCalendarConstants::PROVIDER_INVITE;

        $hidden = static fn (bool $shown): string => $shown ? '' : " style='display:none'";
        $selected = static fn (bool $on): string => $on ? ' selected' : '';

        // La page ne porte que les réglages : toute explication est dans la
        // documentation, que le bouton d'aide de chaque bloc ouvre au bon endroit.

        // Titre d'une partie de la page.
        $part = static function (string $title): void {
            echo "<h2 class='mt-4 mb-3'>" . htmlescape($title) . "</h2>";
        };

        // En-tête d'un bloc de réglage : titre et bouton d'aide.
        $setting = static function (string $title, string $item): void {
            echo "<div class='col-lg-6 d-flex'><div class='card mb-3 w-100'>";
            echo "<div class='card-header'><h3 class='card-title'>" . htmlescape($title) . "</h3>"
                . "<div class='card-actions'>"
                . PluginGlpisyncCalendarHelp::button(PluginGlpisyncCalendarHelp::TAB_SETTINGS, 'Comment ça marche ?', $item)
                . "</div></div>";
            echo "<div class='card-body'>";
        };

        // En-tête d'un bloc « méthode » : titre, nombre de techniciens, bouton d'aide.
        $method = static function (string $provider, string $title) use ($synchronized): void {
            $count = count(array_keys($synchronized, $provider, true));
            echo "<div class='card mb-3'>";
            echo "<div class='card-header'><h3 class='card-title'>" . htmlescape($title) . "</h3>";
            echo "<div class='card-actions d-flex align-items-center gap-2'><span class='badge "
                . ($count > 0 ? 'bg-green text-white' : 'bg-secondary text-white')
                . "'>" . ($count > 0 ? sprintf('%d technicien(s)', $count) : 'Non utilisée') . "</span>"
                . PluginGlpisyncCalendarHelp::button($provider) . "</div>";
            echo "</div>";
            echo "<div class='card-body'>";
        };

        $connection = static function (string $provider, string $label) use ($synchronized): void {
            $error = PluginGlpisyncCalendarConfig::getBlockingError($provider);
            $in_use = in_array($provider, $synchronized, true);
            echo "<div class='mt-3'>";
            // Connexion vide et aucun technicien : cette méthode n'est simplement pas utilisée.
            if ($error !== null && $in_use) {
                echo "<div class='alert alert-warning'>" . htmlescape($error) . "</div>";
            }
            echo "<button type='button' class='btn btn-outline-primary' data-glpisync-action='test_connection' "
                . "data-provider='" . htmlescape($provider) . "' title='Teste les valeurs enregistrées'>"
                . "<i class='ti ti-plug-connected me-1'></i>" . htmlescape($label) . "</button>";
            echo "<div class='alert mt-3 mb-0 d-none glpisync-result' role='status'></div>";
            echo "</div>";
        };

        $technicians = static function (string $provider, string $label) use ($all_users, $synchronized): void {
            echo "<hr class='my-4'>";
            echo "<label class='form-label'>" . htmlescape($label) . "</label>";
            Dropdown::showFromArray('users_' . $provider, $all_users, [
                'values'   => array_keys($synchronized, $provider, true),
                'multiple' => true,
                'width'    => '100%',
            ]);
        };

        echo "<div class='d-flex justify-content-end mt-2'>" . PluginGlpisyncCalendarHelp::documentationButton() . "</div>";

        echo "<form method='post' action='" . htmlescape($web . '/front/config.form.php') . "' autocomplete='off'>";
        echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);

        // ==================================================================
        //  1. Ce qui est synchronisé
        // ==================================================================
        $part('1. Ce qui est synchronisé');
        echo "<div class='row'>";

        // ---- Sens ----
        $direction = self::getDirection();
        $setting('Sens de synchronisation', 'direction');
        echo "<select class='form-select' name='direction' aria-label='Sens de synchronisation'>";
        foreach (self::DIRECTIONS as $value => $label) {
            echo "<option value='" . htmlescape($value) . "'" . $selected($direction === $value) . ">"
                . htmlescape($label) . "</option>";
        }
        echo "</select>";
        echo "</div></div></div>";

        // ---- Rendez-vous privés ----
        $private = self::getPrivateMode();
        $setting('Rendez-vous privés', 'private');
        echo "<select class='form-select' name='private_events' aria-label='Rendez-vous privés'>";
        foreach (self::PRIVATE_MODES as $value => $label) {
            echo "<option value='" . htmlescape($value) . "'" . $selected($private === $value) . ">"
                . htmlescape($label) . "</option>";
        }
        echo "</select>";
        echo "</div></div></div>";

        echo "</div>";

        // ==================================================================
        //  2. Comment GLPI atteint l'agenda
        // ==================================================================
        $part('2. Comment GLPI atteint l’agenda des techniciens');

        // ---- Microsoft ----
        $method($MICROSOFT, 'Outlook — Microsoft 365');

        if (count($applications) > 0) {
            echo "<div class='mb-3'>";
            echo "<label class='form-label' for='glpisync-source'>Application Entra</label>";
            echo "<select class='form-select' id='glpisync-source' name='ms_source' data-glpisync-switch='source'>";
            echo "<option value='own'" . $selected($source === self::SOURCE_OWN)
                . ">Application dédiée à ce plugin</option>";
            foreach ($applications as $id => $row) {
                $name = trim((string) ($row['name'] ?? ''));
                echo "<option value='" . htmlescape(self::SOURCE_OAUTHSSO . $id) . "'"
                    . $selected($source === self::SOURCE_OAUTHSSO . $id) . ">Celle d’OAuthSSO : "
                    . htmlescape($name !== '' ? $name : (string) $row['client_id']) . "</option>";
            }
            echo "</select>";
            echo "</div>";
        } else {
            echo Html::hidden('ms_source', ['value' => self::SOURCE_OWN]);
        }

        echo "<div data-glpisync-source='own'" . $hidden($source === self::SOURCE_OWN) . ">";
        echo "<div class='row'>";
        echo "<div class='col-md-6 mb-3'><label class='form-label' for='glpisync-tenant'>Identifiant du locataire "
            . "(Tenant ID)</label><input class='form-control' type='text' id='glpisync-tenant' name='tenant_id' value='"
            . htmlescape($values['tenant_id']) . "'></div>";
        echo "<div class='col-md-6 mb-3'><label class='form-label' for='glpisync-client'>Identifiant de l’application "
            . "(Client ID)</label><input class='form-control' type='text' id='glpisync-client' name='client_id' value='"
            . htmlescape($values['client_id']) . "'></div>";
        echo "</div>";
        echo "<div class='mb-3'><label class='form-label' for='glpisync-secret'>Secret client</label>"
            . "<input class='form-control' type='password' id='glpisync-secret' name='client_secret' value='' "
            . "autocomplete='new-password' placeholder='"
            . ($values['client_secret'] !== '' ? 'Enregistré — laisser vide pour le conserver' : 'Valeur du secret')
            . "'></div>";
        echo "</div>";

        $connection($MICROSOFT, 'Tester la connexion');
        $technicians($MICROSOFT, 'Techniciens synchronisés avec Outlook');
        echo "</div>";
        echo "</div>";

        // ---- Google ----
        $method($GOOGLE, 'Google Agenda — Google Workspace');

        echo "<div class='mb-3'><label class='form-label' for='glpisync-google-key'>Clé du compte de service "
            . "(fichier JSON)</label><textarea class='form-control font-monospace' rows='4' id='glpisync-google-key' "
            . "name='google_key' placeholder='"
            . (count($google_key) > 0 ? 'Enregistrée — laisser vide pour la conserver' : 'Collez ici le contenu du fichier JSON')
            . "'></textarea></div>";
        if (count($google_key) > 0) {
            echo "<p class='mb-2'>Compte de service enregistré : <strong>"
                . htmlescape((string) ($google_key['client_email'] ?? '')) . "</strong> — ID client à autoriser : "
                . "<code>" . htmlescape((string) ($google_key['client_id'] ?? '')) . "</code></p>";
        }
        $connection($GOOGLE, 'Tester la connexion');
        $technicians($GOOGLE, 'Techniciens synchronisés avec Google Agenda');
        echo "</div>";
        echo "</div>";

        // ---- Invitation ----
        $method($INVITE, 'Invitation par e-mail');

        try {
            $sender = PluginGlpisyncCalendarInviteClient::getSender();
            echo "<p class='mb-0'>Expéditeur des invitations : <strong>" . htmlescape($sender['email']) . "</strong></p>";
        } catch (PluginGlpisyncCalendarApiException $e) {
            echo "<p class='mb-0 text-secondary'>" . htmlescape($e->getMessage()) . "</p>";
        }

        $connection($INVITE, 'Vérifier la messagerie de GLPI');
        $technicians($INVITE, 'Techniciens prévenus par invitation');
        echo "</div>";
        echo "</div>";

        echo "<div class='mb-3'>";
        echo "<button class='btn btn-primary' type='submit' name='update' value='1'>"
            . "<i class='ti ti-device-floppy me-1'></i>Enregistrer</button>";
        echo "</div>";
        echo "</form>";

        // ==================================================================
        //  3. Suivi
        // ==================================================================
        $part('3. Suivi');
        self::renderStatus($synchronized);

        $oauthsso_apps = [];
        foreach ($applications as $row) {
            $oauthsso_apps[] = [
                'name'      => trim((string) ($row['name'] ?? '')),
                'client_id' => trim((string) $row['client_id']),
                'tenant_id' => trim((string) ($row['tenant_id'] ?? '')),
            ];
        }
        PluginGlpisyncCalendarHelp::renderModals(
            $oauthsso_apps,
            (string) ($google_key['client_id'] ?? ''),
            (string) (self::getConnectionSettings()['client_id'] ?? '')
        );

        self::renderScript($web);
    }

    /**
     * Rappel de l'application Entra réellement utilisée, pour les messages de
     * test : on voit tout de suite si c'est la dédiée ou celle d'OAuthSSO.
     */
    public static function describeMicrosoftApplication(): string
    {
        $client_id = self::getConnectionSettings()['client_id'];
        if ($client_id === '') {
            return '';
        }

        $source = self::getMicrosoftSource();
        if ($source === self::SOURCE_OWN) {
            $label = __('application dédiée', 'glpisynccalendar');
        } else {
            $row = self::getOauthssoApplications()[(int) substr($source, strlen(self::SOURCE_OAUTHSSO))] ?? [];
            $name = trim((string) ($row['name'] ?? ''));
            $label = __('application d’OAuthSSO', 'glpisynccalendar') . ($name !== '' ? ' « ' . $name . ' »' : '');
        }

        return sprintf(__('Application utilisée : %1$s (%2$s).', 'glpisynccalendar'), $client_id, $label);
    }

    /**
     * @param array<int,string> $synchronized technicien => agenda
     */
    private static function renderStatus(array $synchronized): void
    {
        $pending = (new PluginGlpisyncCalendarQueueRepository())->countPending();

        echo "<div class='card mb-3'>";
        echo "<div class='card-header'><h3 class='card-title'>Suivi</h3>";
        echo "<div class='card-actions text-secondary'>"
            . htmlescape(self::DIRECTIONS[self::getDirection()]) . ' — '
            . sprintf('%d élément(s) en attente d’envoi', $pending) . "</div>";
        echo "</div>";

        if (count($synchronized) === 0) {
            echo "<div class='card-body text-secondary'>Aucun technicien sélectionné pour l’instant.</div>";
        } else {
            echo "<div class='card-body py-0'><div class='alert my-3 d-none glpisync-result' role='status'></div></div>";
            echo "<div class='table-responsive'>";
            echo "<table class='table table-vcenter card-table'>";
            echo "<thead><tr><th>Technicien</th><th>Méthode</th><th>Adresse</th><th>État</th>"
                . "<th>Dernière synchro</th><th>Dernière erreur</th><th></th></tr></thead><tbody>";

            foreach ($synchronized as $user_id => $provider) {
                $status = self::getUserStatus($user_id);
                $state = PluginGlpisyncCalendarUserState::get($user_id);
                $mailbox = self::getUserMailbox($user_id);
                $last_sync = (string) ($state['last_sync_at'] ?? '');
                $last_error = (string) ($state['last_error'] ?? '');

                echo "<tr>";
                echo "<td>" . htmlescape(getUserName($user_id)) . "</td>";
                echo "<td>" . htmlescape(self::getProviderLabel($provider)) . "</td>";
                echo "<td>" . ($mailbox !== '' ? htmlescape($mailbox) : '—') . "</td>";
                echo "<td><span class='badge " . self::getStatusBadgeClass($status) . "'>"
                    . htmlescape(self::getStatusLabel($status)) . "</span></td>";
                echo "<td>" . ($last_sync !== '' ? Html::convDateTime($last_sync) : '—') . "</td>";
                echo "<td class='text-secondary'>" . ($last_error !== '' ? htmlescape($last_error) : '—') . "</td>";
                echo "<td class='text-end text-nowrap'>";
                echo "<button type='button' class='btn btn-sm btn-outline-primary me-1' "
                    . "data-glpisync-action='test_access' data-user-id='" . (int) $user_id . "'>"
                    . ($provider === PluginGlpisyncCalendarConstants::PROVIDER_INVITE
                        ? 'Envoyer une invitation de test'
                        : 'Tester l’accès')
                    . "</button>";
                echo "<button type='button' class='btn btn-sm btn-outline-secondary' "
                    . "data-glpisync-action='force_sync' data-user-id='" . (int) $user_id . "'>Renvoyer les tâches à venir</button>";
                echo "</td>";
                echo "</tr>";
            }

            echo "</tbody></table></div>";
        }

        $logs = PluginGlpisyncCalendarLogger::getRecent(10);
        if (count($logs) > 0) {
            echo "<div class='card-body border-top'>";
            echo "<div class='fw-bold mb-2'>Dernières erreurs</div>";
            echo "<ul class='list-unstyled mb-0 text-secondary'>";
            foreach ($logs as $log) {
                $who = (int) ($log['users_id'] ?? 0) > 0 ? ' — ' . getUserName((int) $log['users_id']) : '';
                echo "<li class='mb-1'>" . Html::convDateTime((string) $log['date_creation'])
                    . htmlescape($who) . " : " . htmlescape((string) $log['message']) . "</li>";
            }
            echo "</ul>";
            echo "</div>";
        }

        echo "</div>";
    }

    private static function renderScript(string $web): void
    {
        $settings = json_encode([
            'url'  => $web . '/ajax/action.php',
            'csrf' => Session::getNewCSRFToken(),
            'solution' => __('Voir la solution', 'glpisynccalendar'),
        ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        echo <<<HTML
<script>
(function () {
   var settings = {$settings};

   // Champs de l'application dédiée : affichés seulement si c'est elle qui est choisie.
   function applySwitch(select) {
      var attribute = 'data-glpisync-' + select.dataset.glpisyncSwitch;
      var value = select.value.indexOf('oauthsso:') === 0 ? 'oauthsso' : select.value;
      document.querySelectorAll('[' + attribute + ']').forEach(function (block) {
         block.style.display = block.getAttribute(attribute) === value ? '' : 'none';
      });
   }
   document.querySelectorAll('[data-glpisync-switch]').forEach(function (select) {
      select.addEventListener('change', function () { applySwitch(select); });
   });

   // Le résultat s'affiche dans le bloc du bouton cliqué.
   function show(button, ok, message, help) {
      var card = button.closest('.card');
      var box = card ? card.querySelector('.glpisync-result') : null;
      if (!box) {
         window.alert(message);
         return;
      }
      box.className = 'alert glpisync-result ' + (card.querySelector('table') ? 'my-3 ' : 'mt-3 mb-0 ')
         + (ok ? 'alert-success' : 'alert-danger');
      box.textContent = message;

      // Test en échec : un bouton ouvre la documentation sur le paragraphe qui explique cette erreur.
      if (help && help.provider && document.getElementById('glpisync-doc')) {
         var link = document.createElement('button');
         link.type = 'button';
         link.className = 'btn btn-sm btn-outline-danger ms-2';
         link.setAttribute('data-bs-toggle', 'modal');
         link.setAttribute('data-bs-target', '#glpisync-doc');
         link.setAttribute('data-glpisync-doc-open', help.provider);
         link.setAttribute('data-glpisync-help-open', help.item || '');
         link.textContent = settings.solution;
         box.appendChild(link);
      }
      box.scrollIntoView({ block: 'nearest' });
   }

   // GLPI peut réafficher cet onglet sans recharger la page : l'écoute des boutons
   // n'est posée qu'une fois, et se sert des réglages du dernier affichage.
   window.glpisyncCalendarSettings = settings;
   if (window.glpisyncCalendarBound) {
      return;
   }
   window.glpisyncCalendarBound = true;

   document.addEventListener('click', function (event) {
      var current = window.glpisyncCalendarSettings;
      var button = event.target.closest('[data-glpisync-action]');
      if (!button || button.disabled) {
         return;
      }
      event.preventDefault();

      var body = new URLSearchParams();
      body.set('action', button.dataset.glpisyncAction);
      if (button.dataset.userId) {
         body.set('user_id', button.dataset.userId);
      }
      if (button.dataset.provider) {
         body.set('provider', button.dataset.provider);
      }

      button.disabled = true;
      fetch(current.url, {
         method: 'POST',
         credentials: 'same-origin',
         headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-Glpi-Csrf-Token': current.csrf
         },
         body: body
      }).then(function (response) {
         return response.json().catch(function () {
            return { ok: false, message: 'Réponse inattendue du serveur (HTTP ' + response.status + ').' };
         });
      }).then(function (data) {
         show(button, !!data.ok, data.message || 'Réponse vide.', data.help || null);
      }).catch(function () {
         show(button, false, 'Le serveur GLPI ne répond pas.');
      }).finally(function () {
         button.disabled = false;
      });
   });
})();
</script>
HTML;
    }
}
