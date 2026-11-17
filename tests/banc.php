<?php
/**
 * Banc d'essai du plugin, hors GLPI : fausse base en mémoire, faux Microsoft, faux
 * Google, fausse messagerie. Aucun réseau, aucune base, rien n'est écrit ailleurs.
 *
 * Usage : php tests/banc.php [dossier du plugin] [openssl.cnf]
 *   - dossier du plugin : par défaut, le dossier parent de tests/ ;
 *   - openssl.cnf : seulement pour un PHP Windows qui ne trouve pas le sien.
 *
 * Le même fichier sert aux deux branches : il lit dans setup.php la série de GLPI
 * visée (11 ou 12) et contrôle ce qui lui est propre (jeton CSRF, bornes, version).
 * Code de sortie 0 si tout passe.
 */

namespace {
    // Ligne de commande seulement.
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
        exit;
    }
}

namespace Glpi\RichText {
    class RichText
    {
        public static function getTextFromHtml(string $c, bool $a = true, bool $b = false, bool $d = false, bool $e = false, bool $f = false): string
        {
            return html_entity_decode(trim(strip_tags(str_replace(['</p>', '<br>'], "\n", $c))));
        }
    }
}

namespace Glpi\Exception\Http {
    class AccessDeniedHttpException extends \RuntimeException {}
}

namespace {
    error_reporting(E_ALL);
    define('GLPI_ROOT', __DIR__);
    define('UPDATE', 2);
    date_default_timezone_set('Europe/Paris');
    $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s');
    $CFG_GLPI = ['url_base' => 'https://glpi.example.test/glpi', 'root_doc' => '/glpi'];

    class FakeDB
    {
        public array $t = [];
        public array $missing = [];
        private int $seq = 0;

        public function tableExists($t) { return !in_array($t, $this->missing, true); }
        public array $missing_fields = [];
        public array $sql = [];
        public function fieldExists($t, $f, $cache = true) { return !in_array("$t.$f", $this->missing_fields, true); }
        public int $last = 0;
        public function doQuery($q)
        {
            $this->sql[] = $q;
            if (preg_match('/ALTER TABLE `(\w+)` ADD `(\w+)` (.*)$/', $q, $m)) {
                $default = preg_match("/DEFAULT '(\w+)'/", $m[3], $d) ? $d[1] : null;
                $this->missing_fields = array_values(array_diff($this->missing_fields, ["$m[1].$m[2]"]));
                foreach ($this->t[$m[1]] ?? [] as $i => $r) { $this->t[$m[1]][$i][$m[2]] = $default; }
            }
        }

        private function match(array $row, array $where): bool
        {
            foreach ($where as $k => $v) {
                if (is_int($k)) {
                    if (!$this->match($row, $v)) { return false; }
                    continue;
                }
                if ($k === 'NOT') {
                    if ($this->match($row, $v)) { return false; }
                    continue;
                }
                $cur = $row[$k] ?? null;
                if (is_array($v) && isset($v[0]) && in_array($v[0], ['<=', '>=', '<', '>'], true)) {
                    $ok = match ($v[0]) {
                        '<=' => $cur !== null && $cur <= $v[1],
                        '>=' => $cur !== null && $cur >= $v[1],
                        '<'  => $cur !== null && $cur < $v[1],
                        '>'  => $cur !== null && $cur > $v[1],
                    };
                    if (!$ok) { return false; }
                } elseif (is_array($v)) {
                    if (!in_array($cur, $v)) { return false; }
                } elseif ($v === null) {
                    if ($cur !== null) { return false; }
                } elseif ((string) $cur !== (string) $v) {
                    return false;
                }
            }
            return true;
        }

        public function request(array $c)
        {
            $rows = array_values(array_filter($this->t[$c['FROM']] ?? [], fn ($r) => $this->match($r, $c['WHERE'] ?? [])));
            if (isset($c['ORDER'])) {
                $order = (array) $c['ORDER'];
                usort($rows, function ($a, $b) use ($order) {
                    foreach ($order as $o) {
                        [$f, $d] = array_pad(explode(' ', $o), 2, 'ASC');
                        $cmp = ($a[$f] ?? null) <=> ($b[$f] ?? null);
                        if ($cmp !== 0) { return $d === 'DESC' ? -$cmp : $cmp; }
                    }
                    return 0;
                });
            }
            if (isset($c['LIMIT'])) { $rows = array_slice($rows, 0, $c['LIMIT']); }
            return new ArrayIterator($rows);
        }

        public function insert($table, array $v)
        {
            $v['id'] = $v['id'] ?? ++$this->seq;
            $this->last = (int) $v['id'];
            $this->t[$table][] = $v;
        }

        public function update($table, array $v, array $where)
        {
            foreach ($this->t[$table] ?? [] as $i => $r) {
                if ($this->match($r, $where)) { $this->t[$table][$i] = array_merge($r, $v); }
            }
        }

        public function delete($table, array $where)
        {
            $this->t[$table] = array_values(array_filter($this->t[$table] ?? [], fn ($r) => !$this->match($r, $where)));
        }
    }

    function countElementsInTable($t, $w = []) { global $DB; return count(iterator_to_array($DB->request(['FROM' => $t, 'WHERE' => $w]))); }
    function htmlescape($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
    function __($text, $domain = 'glpi') { return $text; }
    function formatUserName($id, $login, $realname, $firstname) { return trim("$realname $firstname") ?: $login; }
    function getUserName($id) { return 'Utilisateur ' . $id; }
    function plugin_glpisynccalendar_get_web_dir() { return 'https://glpi.example.test/glpi/plugins/glpisynccalendar'; }

    class CommonGLPI { public static function createTabEntry($text, $nb = 0, ?string $form_itemtype = null, string $icon = '', ?int $total_nb = null) { return '<span class="d-flex align-items-center"><i class="' . $icon . ' me-2"></i>' . $text . '</span>'; } }
    class CommonDBTM extends CommonGLPI
    {
        public array $fields = [];
        public static string $table = '';
        public static array $last_input = [];
        public function getFromDB($id)
        {
            global $DB;
            foreach ($DB->request(['FROM' => static::$table, 'WHERE' => ['id' => $id]]) as $r) { $this->fields = $r; return true; }
            return false;
        }
        public function getID() { return (int) ($this->fields['id'] ?? 0); }

        private function toRow(array $input, array $row): array
        {
            if (isset($input['plan'])) { $row['begin'] = $input['plan']['begin']; $row['end'] = $input['plan']['end']; }
            foreach ($input as $k => $v) { if ($k !== 'plan' && $k[0] !== '_') { $row[$k] = $v; } }
            if ($this instanceof TicketTask && isset($input['plan'])) { $row['actiontime'] = strtotime($row['end']) - strtotime($row['begin']); }
            return $row;
        }
        private function hook(string $kind): void
        {
            if ($this instanceof TicketTask || $this instanceof PlanningExternalEvent) {
                $kind === 'delete' ? PluginGlpisyncCalendarHookHandler::onDelete($this) : PluginGlpisyncCalendarHookHandler::onChange($this);
            }
        }
        public function add(array $input)
        {
            global $DB;
            static::$last_input = $input;
            $DB->insert(static::$table, $this->toRow($input, []));
            $id = $DB->last;
            $this->getFromDB($id);
            $this->hook('add');
            return $id;
        }
        public function update(array $input)
        {
            global $DB;
            static::$last_input = $input;
            if (!$this->getFromDB($input['id'])) { return false; }
            $DB->update(static::$table, $this->toRow($input, $this->fields), ['id' => $input['id']]);
            $this->getFromDB($input['id']);
            $this->hook('update');
            return true;
        }
        public function delete(array $input, $force = false)
        {
            global $DB;
            if (!$this->getFromDB($input['id'])) { return false; }
            $DB->delete(static::$table, ['id' => $input['id']]);
            $this->hook('delete');
            return true;
        }
    }
    class TicketTask extends CommonDBTM { public static string $table = 'glpi_tickettasks'; }
    class PlanningExternalEvent extends CommonDBTM { public static string $table = 'glpi_planningexternalevents'; }
    class Ticket extends CommonDBTM { public static string $table = 'glpi_tickets'; }
    class Entity extends CommonDBTM { public static string $table = 'glpi_entities'; }
    class User extends CommonDBTM { public static string $table = 'glpi_users'; }
    class GLPIKey
    {
        public function encrypt($v) { return 'enc:' . base64_encode($v); }
        public function decrypt($v) { return str_starts_with((string) $v, 'enc:') ? base64_decode(substr($v, 4)) : ''; }
    }
    // Comme GLPI : les réglages déclarés « secured_configs » sont chiffrés à l'écriture, pas déchiffrés à la lecture.
    class Config extends CommonDBTM
    {
        public static array $store = [];
        public static function getTable() { return 'glpi_configs'; }
        public static function getEmailSender($entity = null, $no_reply = false) { return ['email' => 'noreply@glpi.test', 'name' => 'GLPI']; }
        public static function getConfigurationValues($c, $n = []) { return array_intersect_key(self::$store[$c] ?? [], array_flip($n)); }
        public static function setConfigurationValues($c, $v)
        {
            foreach ($v as $k => $value) {
                $secured = $c === 'plugin:glpisynccalendar' && in_array($k, PluginGlpisyncCalendarConstants::SECURED_CONFIGS, true);
                self::$store[$c][$k] = ($secured && $value !== '') ? (new GLPIKey())->encrypt($value) : $value;
            }
        }
    }
    class UserEmail { public static array $m = []; public static function getDefaultForUser($id) { return self::$m[$id] ?? ''; } }
    class Plugin { public static array $active = ['rp' => true, 'oauthsso' => true]; public static function isPluginActive($k) { return !empty(self::$active[$k]); } }
    class PluginRpQrcode { public static function getTicketUrl(int $id): string { return 'https://glpi.example.test/glpi/plugins/rp/front/mobile.php?id=' . $id . '&k=abc'; } }
    class Session
    {
        public static bool $admin = true;
        public static int $csrf_calls = 0;
        public static function getNewCSRFToken() { self::$csrf_calls++; return 'csrf'; }
        public static function getLoginUserID() { return 1; }
        public static function haveRight($a, $b) { return self::$admin; }
    }
    class Toolbox { public static function logInFile($f, $m) { echo "LOG $m"; } }
    class CronTask { public int $volume = 0; public array $logs = []; public function addVolume($n) { $this->volume += $n; } public function log($m) { $this->logs[] = $m; } }
    class Html
    {
        public static function hidden($n, $o = []) { return "<input type='hidden' name='$n' value='" . ($o['value'] ?? '') . "'>"; }
        public static function convDateTime($d) { return (string) $d; }
    }
    class Dropdown
    {
        public static array $seen = [];
        public static function showFromArray($name, array $elements, array $options = []) { self::$seen[$name] = [$elements, $options]; echo "<select name='$name'></select>"; }
    }

    $plugin = rtrim($argv[1] ?? dirname(__DIR__), '/\\');
    $openssl = isset($argv[2]) ? ['config' => $argv[2]] : [];
    foreach (['Constants', 'Http', 'EventData', 'EventMap', 'CalendarClient', 'GraphClient', 'GoogleClient', 'InviteClient', 'Logger', 'UserState', 'Config', 'Help', 'QueueRepository', 'SyncService', 'PullService', 'QueueProcessor', 'HookHandler'] as $f) {
        require $plugin . '/inc/' . $f . '.php';
    }

    /** Faux agenda : mêmes règles que les vrais connecteurs, sans réseau. */
    class FakeClient implements PluginGlpisyncCalendarCalendarClient
    {
        public array $events = [];   // adresse => [id => rendez-vous]
        public array $calls = [];
        public array $unknown = [];  // adresses que le fournisseur ne connaît pas
        public ?PluginGlpisyncCalendarApiException $fail = null;
        public int $n = 0;

        private function gate(string $op, string $mailbox): void
        {
            $this->calls[] = $op . ':' . $mailbox;
            if ($this->fail !== null) { throw $this->fail; }
            if (in_array($mailbox, $this->unknown, true)) { throw new PluginGlpisyncCalendarApiException('mailbox_not_found', 'boite introuvable pour ' . $mailbox, 404); }
        }
        private static function pushed(array $event): array
        {
            return $event + ['all_day' => false, 'preview' => '', 'location' => ''];
        }
        public function addRemote(string $mailbox, string $id, string $subject, string $start, string $end, bool $all_day = false, string $location = '', string $preview = ''): void
        {
            $this->events[$mailbox][$id] = ['subject' => PluginGlpisyncCalendarEventData::subject($subject), 'all_day' => $all_day, 'start' => $start, 'end' => $end, 'preview' => $preview, 'location' => $location];
        }
        public function getLabel(): string { return 'Faux agenda'; }
        public function createEvent(string $mailbox, array $event): string
        {
            $this->gate('create', $mailbox);
            $id = 'EV' . (++$this->n);
            $this->events[$mailbox][$id] = self::pushed($event);
            return $id;
        }
        public function updateEvent(string $mailbox, string $id, array $event): string
        {
            $this->gate('update', $mailbox);
            if (!isset($this->events[$mailbox][$id])) { throw new PluginGlpisyncCalendarApiException('event_gone', 'disparu', 404); }
            $this->events[$mailbox][$id] = self::pushed($event);
            return $id;
        }
        public function deleteEvent(string $mailbox, string $id): void
        {
            $this->gate('delete', $mailbox);
            if (!isset($this->events[$mailbox][$id])) { throw new PluginGlpisyncCalendarApiException('event_gone', 'disparu', 404); }
            unset($this->events[$mailbox][$id]);
        }
        public function listEvents(string $mailbox, string $from, string $to): array
        {
            $this->gate('list', $mailbox);
            $list = [];
            foreach ($this->events[$mailbox] ?? [] as $id => $e) {
                $list[] = ['id' => (string) $id, 'subject' => $e['subject'], 'all_day' => $e['all_day'], 'start' => $e['start'], 'end' => $e['end'], 'preview' => $e['preview'], 'location' => $e['location'], 'private' => !empty($e['private'])];
            }
            return $list;
        }
        public function updateEventFields(string $mailbox, string $id, array $event): void
        {
            $this->gate('fields', $mailbox);
            if (!isset($this->events[$mailbox][$id])) { throw new PluginGlpisyncCalendarApiException('event_gone', 'disparu', 404); }
            $this->events[$mailbox][$id] = $event + $this->events[$mailbox][$id];
        }
        public function testConnection(): string { return 'ok'; }
        public function testAccess(string $mailbox): string { $this->gate('test', $mailbox); return 'ok ' . $mailbox; }
    }

    $ok = 0; $ko = 0;
    function check(string $label, bool $cond, $detail = null): void
    {
        global $ok, $ko;
        if ($cond) { $ok++; echo "  ok   $label\n"; return; }
        $ko++;
        echo "  ECHEC $label" . ($detail !== null ? ' -> ' . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : '') . "\n";
    }
    function resetStatics(): void
    {
        foreach ([['PluginGlpisyncCalendarConfig', ['installed' => null, 'values' => null, 'clients' => [], 'mailbox_cache' => []]], ['PluginGlpisyncCalendarUserState', ['cache' => []]]] as [$class, $props]) {
            foreach ($props as $name => $value) {
                $p = new ReflectionProperty($class, $name);
                $p->setAccessible(true);
                $p->setValue(null, $value);
            }
        }
    }
    $thrown = function (callable $f): ?PluginGlpisyncCalendarApiException {
        try { $f(); } catch (PluginGlpisyncCalendarApiException $e) { return $e; }
        return null;
    };

    $C = 'PluginGlpisyncCalendarConstants';
    $E = 'PluginGlpisyncCalendarApiException';
    $DB = new FakeDB();
    $DB->t['glpi_entities'][] = ['id' => 5, 'name' => 'ACME'];
    $DB->t['glpi_tickets'][] = ['id' => 55380, 'name' => 'Intervention SAV : NAS <1>', 'entities_id' => 5];
    $DB->t['glpi_tickettasks'][] = ['id' => 10, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>Remplacer le disque &amp; tester</p>', 'begin' => '2026-11-20 09:00:00', 'end' => '2026-11-20 11:00:00'];
    UserEmail::$m = [2 => 'alice@acme.test', 3 => 'bob@acme.test', 4 => 'carl@acme.test'];
    PluginGlpisyncCalendarUserState::setAll([2 => 'microsoft', 3 => 'microsoft']);

    $agendas = ['microsoft' => new FakeClient(), 'google' => new FakeClient()];
    $agenda = $agendas['microsoft'];
    $svc = new PluginGlpisyncCalendarSyncService(fn (string $p) => $agendas[$p]);
    $row = fn (string $action = 'upsert', string $type = 'TicketTask', int $id = 10) => ['itemtype' => $type, 'items_id' => $id, 'action' => $action];
    $setTask = function (array $v) use ($DB) { $DB->update('glpi_tickettasks', $v, ['id' => 10]); };
    $maps = fn () => array_map(fn ($m) => $m['users_id'] . ':' . $m['event_id'], $DB->t[$C::TABLE_EVENTS] ?? []);
    $status = fn (int $u) => PluginGlpisyncCalendarConfig::getUserStatus($u);

    echo "1. Creation\n";
    $r = $svc->processQueueItem($row());
    check('issue = success', $r['status'] === 'success', $r);
    $p = array_values($agenda->events['alice@acme.test'] ?? [[]])[0];
    check('objet', ($p['subject'] ?? '') === '[GLPI] Ticket 55380 - Intervention SAV : NAS <1>', $p);
    check('debut et fin en UTC (09:00 Paris = 08:00 UTC)', $p['start'] === '2026-11-20T08:00:00' && $p['end'] === '2026-11-20T10:00:00', $p);
    $b = $p['body_html'];
    check('client, titre echappe, description', str_contains($b, '<b>Client :</b> ACME') && str_contains($b, 'NAS &lt;1&gt;') && str_contains($b, 'Remplacer le disque &amp; tester'), $b);
    check('lien de signature RP', str_contains($b, 'href="https://glpi.example.test/glpi/plugins/rp/front/mobile.php?id=55380&amp;k=abc"'), $b);
    check('lien du ticket', str_contains($b, 'href="https://glpi.example.test/glpi/front/ticket.form.php?id=55380"'), $b);
    $m = $DB->t[$C::TABLE_EVENTS][0];
    check('correspondance : fournisseur et adresse memorises', $m['provider'] === 'microsoft' && $m['mailbox'] === 'alice@acme.test', $m);
    check('suivi : synchronise', $status(2) === $C::STATUS_OK);

    echo "2. Rien n'a change\n";
    $agenda->calls = [];
    $r = $svc->processQueueItem($row());
    check('success sans appel', $r['status'] === 'success' && $agenda->calls === [], $agenda->calls);

    echo "3. Dates modifiees\n";
    $setTask(['begin' => '2026-11-21 14:00:00', 'end' => '2026-11-21 15:00:00']);
    $agenda->calls = [];
    $svc->processQueueItem($row());
    check('mise a jour, pas de doublon', $agenda->calls === ['update:alice@acme.test'] && count($agenda->events['alice@acme.test']) === 1, $agenda->calls);

    echo "4. Reattribution a bob\n";
    $setTask(['users_id_tech' => 3]);
    $agenda->calls = [];
    $svc->processQueueItem($row());
    check('cree chez bob puis retire chez alice', $agenda->calls === ['create:bob@acme.test', 'delete:alice@acme.test'], $agenda->calls);
    check('une seule correspondance (bob)', count($maps()) === 1 && str_starts_with($maps()[0], '3:'), $maps());

    echo "5. Reattribution a un technicien non synchronise\n";
    $setTask(['users_id_tech' => 4]);
    $r = $svc->processQueueItem($row());
    check('ignore et retire chez bob', $r['status'] === 'ignored' && count($agenda->events['bob@acme.test']) === 0 && $maps() === [], [$r, $maps()]);

    echo "6. Retour a alice, rendez-vous supprime dans l'agenda\n";
    $setTask(['users_id_tech' => 2]);
    $svc->processQueueItem($row());
    $agenda->events['alice@acme.test'] = [];
    $setTask(['end' => '2026-11-21 16:00:00']);
    $agenda->calls = [];
    $r = $svc->processQueueItem($row());
    check('recree', $r['status'] === 'success' && $agenda->calls === ['update:alice@acme.test', 'create:alice@acme.test'] && count($maps()) === 1, $agenda->calls);

    echo "7. Acces refuse\n";
    $setTask(['end' => '2026-11-21 17:00:00']);
    $agenda->fail = new PluginGlpisyncCalendarApiException($E::DENIED, 'acces refuse a alice', 403);
    $r = $svc->processQueueItem($row());
    check('en attente 15 min, sans arret du passage', $r['status'] === 'deferred' && $r['retry_in'] === 900 && empty($r['unreachable']), $r);
    check('suivi : erreur visible', $status(2) === $C::STATUS_ERROR);
    $logs = count($DB->t[$C::TABLE_LOGS] ?? []);
    $svc->processQueueItem($row());
    check('journal : une seule ligne pour un refus qui dure', $logs === 1 && count($DB->t[$C::TABLE_LOGS]) === 1, $DB->t[$C::TABLE_LOGS] ?? []);

    echo "8. Service en panne, connexion a corriger\n";
    $agenda->fail = new PluginGlpisyncCalendarApiException($E::UNREACHABLE, 'injoignable');
    $r = $svc->processQueueItem($row());
    check('panne : en attente 5 min + arret du passage', $r['status'] === 'deferred' && $r['retry_in'] === 300 && !empty($r['unreachable']), $r);
    $agenda->fail = new PluginGlpisyncCalendarApiException($E::CONFIG, 'secret refuse');
    $r = $svc->processQueueItem($row());
    check('connexion a corriger : en attente, sans arret', $r['status'] === 'deferred' && empty($r['unreachable']), $r);
    $agenda->fail = new PluginGlpisyncCalendarApiException($E::MAILBOX_NOT_FOUND, 'boite inconnue', 404);
    $r = $svc->processQueueItem($row());
    check('boite inconnue : erreur de l element', $r['status'] === 'error', $r);

    echo "9. Retour a la normale\n";
    $agenda->fail = null;
    $r = $svc->processQueueItem($row());
    check('repart seul', $r['status'] === 'success' && array_values($agenda->events['alice@acme.test'])[0]['end'] === '2026-11-21T16:00:00', $r);
    check('suivi : de nouveau synchronise', $status(2) === $C::STATUS_OK);

    echo "10. Adresse du technicien modifiee\n";
    UserEmail::$m[2] = 'alice.martin@acme.test';
    resetStatics();
    $agenda->calls = [];
    $r = $svc->processQueueItem($row());
    check('retire a l ancienne adresse, cree a la nouvelle', $agenda->calls === ['delete:alice@acme.test', 'create:alice.martin@acme.test'] && $DB->t[$C::TABLE_EVENTS][0]['mailbox'] === 'alice.martin@acme.test', $agenda->calls);
    UserEmail::$m[2] = 'alice@acme.test';
    resetStatics();
    $svc->processQueueItem($row());

    echo "11. Dates retirees, puis suppression\n";
    $setTask(['begin' => null, 'end' => null]);
    $r = $svc->processQueueItem($row());
    check('rendez-vous retire', $r['status'] === 'ignored' && count($agenda->events['alice@acme.test']) === 0 && $maps() === [], $r);
    $setTask(['begin' => '2026-11-22 09:00:00', 'end' => '2026-11-22 10:00:00']);
    $svc->processQueueItem($row());
    $DB->delete('glpi_tickettasks', ['id' => 10]);
    $r = $svc->processQueueItem($row('delete'));
    check('retire a la suppression de la tache', $r['status'] === 'success' && count($agenda->events['alice@acme.test']) === 0 && $maps() === [], $r);

    echo "12. Sans plugin RP, sans adresse mail, evenement de planning\n";
    Plugin::$active['rp'] = false;
    $DB->t['glpi_tickettasks'][] = ['id' => 11, 'tickets_id' => 55380, 'users_id_tech' => 3, 'content' => '', 'begin' => '2026-11-23 09:00:00', 'end' => '2026-11-23 09:00:00'];
    $svc->processQueueItem($row('upsert', 'TicketTask', 11));
    $p = array_values($agenda->events['bob@acme.test'])[0];
    check('pas de lien de signature, lien du ticket present', !str_contains($p['body_html'], 'mobile.php') && str_contains($p['body_html'], 'ticket.form.php?id=55380'), $p['body_html']);
    check('fin = debut -> 30 minutes', $p['end'] === '2026-11-23T08:30:00', $p['end']);
    PluginGlpisyncCalendarUserState::setAll([2 => 'microsoft', 3 => 'microsoft', 9 => 'microsoft']);
    $DB->t['glpi_tickettasks'][] = ['id' => 12, 'tickets_id' => 55380, 'users_id_tech' => 9, 'content' => '', 'begin' => '2026-11-23 09:00:00', 'end' => '2026-11-23 10:00:00'];
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 12));
    check('erreur : adresse manquante', $r['status'] === 'error' && $status(9) === $C::STATUS_NO_MAILBOX, $r);
    $DB->t['glpi_planningexternalevents'][] = ['id' => 7, 'users_id' => 2, 'name' => 'Formation', 'text' => '<p>Salle 2</p>', 'begin' => '2026-11-24 09:00:00', 'end' => '2026-11-24 12:00:00'];
    $r = $svc->processQueueItem($row('upsert', 'PlanningExternalEvent', 7));
    $p = array_values($agenda->events['alice@acme.test'])[0] ?? [];
    check('evenement de planning pousse', $r['status'] === 'success' && ($p['subject'] ?? '') === '[GLPI] Formation' && str_contains($p['body_html'], 'Salle 2'), $r);

    echo "13. Hooks -> file\n";
    $DB->t[$C::TABLE_QUEUE] = [];
    $task = new TicketTask();
    $task->fields = ['id' => 11, 'users_id_tech' => 3];
    PluginGlpisyncCalendarHookHandler::onChange($task);
    PluginGlpisyncCalendarHookHandler::onChange($task);
    check('ajout puis modification : une seule ligne', count($DB->t[$C::TABLE_QUEUE]) === 1 && $DB->t[$C::TABLE_QUEUE][0]['action'] === 'upsert', $DB->t[$C::TABLE_QUEUE]);
    PluginGlpisyncCalendarHookHandler::onDelete($task);
    check('suppression notee sur la meme ligne', count($DB->t[$C::TABLE_QUEUE]) === 1 && $DB->t[$C::TABLE_QUEUE][0]['action'] === 'delete');
    PluginGlpisyncCalendarHookHandler::onChange(new Ticket());
    check('autres objets ignores', count($DB->t[$C::TABLE_QUEUE]) === 1);

    echo "14. Passage de l'action automatique\n";
    $DB->t[$C::TABLE_QUEUE] = [];
    $q = new PluginGlpisyncCalendarQueueRepository();
    $DB->update('glpi_tickettasks', ['end' => '2026-11-23 10:30:00'], ['id' => 11]);
    $DB->update('glpi_planningexternalevents', ['end' => '2026-11-24 12:30:00'], ['id' => 7]);
    $q->enqueue('upsert', 'TicketTask', 11);
    $q->enqueue('upsert', 'TicketTask', 12);
    $q->enqueue('upsert', 'PlanningExternalEvent', 7);
    $cron = new CronTask();
    $stats = (new PluginGlpisyncCalendarQueueProcessor($q, $svc))->process($cron);
    check('2 reussis, 1 en erreur', $stats['success'] === 2 && $stats['errors'] === 1 && $stats['processed'] === 3, $stats);
    $left = $DB->t[$C::TABLE_QUEUE];
    check('seule la ligne en erreur reste, 1 essai, plus tard', count($left) === 1 && (int) $left[0]['items_id'] === 12 && $left[0]['attempts'] === 1 && $left[0]['next_try_at'] > $_SESSION['glpi_currenttime'], $left);
    $DB->update($C::TABLE_QUEUE, ['next_try_at' => '2000-01-01 00:00:00', 'date_creation' => date('Y-m-d H:i:s', time() - 8 * 86400), 'attempts' => 30], ['items_id' => 12]);
    $stats = (new PluginGlpisyncCalendarQueueProcessor($q, $svc))->process($cron);
    check('en erreur depuis 8 jours : retiree', $stats['dropped'] === 1 && $DB->t[$C::TABLE_QUEUE] === [], $stats);

    $DB->update('glpi_tickettasks', ['end' => '2026-11-23 11:00:00'], ['id' => 11]);
    $DB->update('glpi_planningexternalevents', ['end' => '2026-11-24 13:00:00'], ['id' => 7]);
    $q->enqueue('upsert', 'TicketTask', 11);
    $q->enqueue('upsert', 'PlanningExternalEvent', 7);
    $agenda->fail = new PluginGlpisyncCalendarApiException($E::UNREACHABLE, 'injoignable');
    $agenda->calls = [];
    $stats = (new PluginGlpisyncCalendarQueueProcessor($q, $svc))->process($cron);
    check('panne : un seul appel puis arret', count($agenda->calls) === 1 && $stats['deferred'] === 1 && $stats['processed'] === 1, [$agenda->calls, $stats]);
    check('les deux lignes restent, sans essai compte', count($DB->t[$C::TABLE_QUEUE]) === 2 && array_sum(array_column($DB->t[$C::TABLE_QUEUE], 'attempts')) === 0);
    $agenda->fail = null;
    $DB->update($C::TABLE_QUEUE, ['next_try_at' => '2000-01-01 00:00:00'], []);
    $stats = (new PluginGlpisyncCalendarQueueProcessor($q, $svc))->process($cron);
    check('panne finie : tout part', $stats['success'] === 2 && $DB->t[$C::TABLE_QUEUE] === [], $stats);

    echo "15. Connecteur Outlook (faux Microsoft)\n";
    $http = [];
    $jwt = fn (array $claims) => 'h.' . rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=') . '.s';
    $ms = ['token_status' => 200, 'roles' => ['Calendars.ReadWrite'], 'api' => null];
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) use (&$http, &$ms, $jwt) {
        $http[] = [$method, $url, $headers, $body];
        if (str_contains($url, 'login.microsoftonline.com')) {
            return $ms['token_status'] === 200
                ? ['status' => 200, 'body' => json_encode(['access_token' => $jwt(['roles' => $ms['roles']]), 'expires_in' => 3600])]
                : ['status' => $ms['token_status'], 'body' => json_encode(['error' => 'invalid_client', 'error_description' => "AADSTS7000215: Invalid client secret provided.\r\nTrace ID: x"])];
        }
        if ($ms['api'] !== null) { return $ms['api']; }
        return ['status' => $method === 'DELETE' ? 204 : 200, 'body' => json_encode(['id' => 'AAMk-1', 'name' => 'Calendrier'])];
    };
    $settings = ['tenant_id' => 'tenant-1', 'client_id' => 'cid', 'client_secret' => 's3cret'];
    $event = ['subject' => 'Sujet', 'body_html' => '<p>Corps</p>', 'start' => '2026-11-20T08:00:00', 'end' => '2026-11-20T10:00:00'];
    $g = new PluginGlpisyncCalendarGraphClient($settings);
    $id = $g->createEvent('alice@acme.test', $event);
    check('jeton demande au bon locataire, en client_credentials', $http[0][1] === 'https://login.microsoftonline.com/tenant-1/oauth2/v2.0/token' && str_contains($http[0][3], 'grant_type=client_credentials') && str_contains($http[0][3], 'scope=https%3A%2F%2Fgraph.microsoft.com%2F.default') && str_contains($http[0][3], 'client_secret=s3cret'), $http[0]);
    $sent = json_decode($http[1][3], true);
    check('creation dans la boite du technicien', $id === 'AAMk-1' && $http[1][0] === 'POST' && $http[1][1] === 'https://graph.microsoft.com/v1.0/users/alice%40acme.test/events', $http[1][1]);
    check('contenu : HTML, UTC, categorie GLPI', $sent['body'] === ['contentType' => 'HTML', 'content' => '<p>Corps</p>'] && $sent['start'] === ['dateTime' => '2026-11-20T08:00:00', 'timeZone' => 'UTC'] && $sent['categories'] === ['GLPI'] && $sent['subject'] === 'Sujet', $sent);
    $g->updateEvent('alice@acme.test', 'AAMk-1', $event);
    $g->deleteEvent('alice@acme.test', 'AAMk-1');
    check('un seul jeton pour trois appels', count($http) === 4 && $http[2][0] === 'PATCH' && $http[3][0] === 'DELETE' && str_ends_with($http[3][1], '/events/AAMk-1'), array_column($http, 1));
    check('test de connexion : permission presente', str_contains($g->testConnection(), 'Calendars.ReadWrite'));
    $ms['roles'] = [];
    $e = $thrown(fn () => (new PluginGlpisyncCalendarGraphClient($settings))->testConnection());
    check('test de connexion : permission absente signalee', $e !== null && $e->getKind() === $E::DENIED && str_contains($e->getMessage(), 'consentement'), $e?->getMessage());
    $ms['roles'] = ['Calendars.ReadWrite'];
    foreach ([[403, false, $E::DENIED], [404, false, $E::MAILBOX_NOT_FOUND], [503, false, $E::UNREACHABLE], [429, false, $E::UNREACHABLE], [400, false, $E::REJECTED]] as [$code, $unused, $kind]) {
        $ms['api'] = ['status' => $code, 'body' => json_encode(['error' => ['message' => 'refus']])];
        $e = $thrown(fn () => $g->createEvent('alice@acme.test', $event));
        check("creation, reponse $code -> $kind", $e !== null && $e->getKind() === $kind, $e?->getKind());
    }
    $ms['api'] = ['status' => 404, 'body' => '{}'];
    $e = $thrown(fn () => $g->updateEvent('alice@acme.test', 'X', $event));
    check('mise a jour, reponse 404 -> rendez-vous disparu', $e !== null && $e->getKind() === $E::EVENT_GONE);
    $ms['api'] = null;
    $ms['token_status'] = 401;
    $bad = new PluginGlpisyncCalendarGraphClient($settings);
    $n = count($http);
    $e = $thrown(fn () => $bad->createEvent('alice@acme.test', $event));
    check('secret refuse -> connexion a corriger, message court', $e !== null && $e->getKind() === $E::CONFIG && str_contains($e->getMessage(), 'Invalid client secret') && !str_contains($e->getMessage(), 'Trace ID'), $e?->getMessage());
    $thrown(fn () => $bad->createEvent('bob@acme.test', $event));
    check('refus memorise : pas de second appel a Microsoft', count($http) === $n + 1, count($http) - $n);

    echo "16. Connecteur Google Agenda (faux Google)\n";
    $pkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $openssl);
    openssl_pkey_export($pkey, $pem, null, $openssl ?: null);
    $public = openssl_pkey_get_details($pkey)['key'];
    $key = ['type' => 'service_account', 'client_email' => 'glpi@projet.iam.gserviceaccount.com', 'private_key' => $pem, 'client_id' => '1234567890'];
    $http = [];
    $go = ['token' => null, 'api' => null];
    $assertions = [];
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) use (&$http, &$go, &$assertions, $public) {
        $http[] = [$method, $url, $headers, $body];
        if ($url === 'https://oauth2.googleapis.com/token') {
            parse_str($body, $form);
            [$h, $c, $s] = explode('.', $form['assertion']);
            $dec = fn ($x) => base64_decode(strtr($x, '-_', '+/'));
            $assertions[] = ['grant' => $form['grant_type'], 'claims' => json_decode($dec($c), true), 'header' => json_decode($dec($h), true), 'valid' => openssl_verify("$h.$c", $dec($s), $public, OPENSSL_ALGO_SHA256) === 1];
            if ($go['token'] !== null) { return $go['token']; }
            return ['status' => 200, 'body' => json_encode(['access_token' => 'tok-' . ($assertions[count($assertions) - 1]['claims']['sub'] ?? 'sa'), 'expires_in' => 3600])];
        }
        if ($go['api'] !== null) { return $go['api']; }
        return ['status' => $method === 'DELETE' ? 204 : 200, 'body' => json_encode(['id' => 'gev1'])];
    };
    $gc = new PluginGlpisyncCalendarGoogleClient($key);
    $id = $gc->createEvent('alice@acme.test', $event);
    $a = $assertions[0];
    check('demande signee (RS256) et verifiable avec la cle publique', $a['valid'] && $a['header']['alg'] === 'RS256' && $a['grant'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer', $a);
    check('au nom du technicien, portee agenda', $a['claims']['iss'] === $key['client_email'] && $a['claims']['sub'] === 'alice@acme.test' && $a['claims']['scope'] === 'https://www.googleapis.com/auth/calendar.events' && $a['claims']['aud'] === 'https://oauth2.googleapis.com/token' && $a['claims']['exp'] - $a['claims']['iat'] === 3060, $a['claims']);
    $sent = json_decode($http[1][3], true);
    check('creation dans l agenda principal, jeton du technicien', $id === 'gev1' && $http[1][1] === 'https://www.googleapis.com/calendar/v3/calendars/primary/events' && in_array('Authorization: Bearer tok-alice@acme.test', $http[1][2], true), $http[1]);
    check('contenu : resume, description HTML, heures UTC', $sent === ['summary' => 'Sujet', 'description' => '<p>Corps</p>', 'start' => ['dateTime' => '2026-11-20T08:00:00Z'], 'end' => ['dateTime' => '2026-11-20T10:00:00Z']], $sent);
    $gc->updateEvent('alice@acme.test', 'gev1', $event);
    $gc->createEvent('bob@acme.test', $event);
    check('jeton reutilise pour alice, nouveau jeton pour bob', count($assertions) === 2 && $assertions[1]['claims']['sub'] === 'bob@acme.test' && json_decode($http[2][3], true)['status'] === 'confirmed', count($assertions));
    $gc->testConnection();
    check('test de connexion : jeton du compte de service (sans sub)', !isset($assertions[2]['claims']['sub']));
    check('test d acces', str_contains($gc->testAccess('alice@acme.test'), 'OK') && str_contains($http[count($http) - 1][1], '/calendars/primary/events?maxResults=1'));
    $go['api'] = ['status' => 410, 'body' => json_encode(['error' => ['message' => 'Resource has been deleted']])];
    $e = $thrown(fn () => $gc->deleteEvent('alice@acme.test', 'gev1'));
    check('suppression, reponse 410 -> rendez-vous disparu', $e !== null && $e->getKind() === $E::EVENT_GONE);
    $go['api'] = ['status' => 403, 'body' => json_encode(['error' => ['message' => 'Rate Limit Exceeded', 'errors' => [['reason' => 'rateLimitExceeded']]]])];
    $e = $thrown(fn () => $gc->createEvent('alice@acme.test', $event));
    check('403 limite de debit -> on attend', $e !== null && $e->getKind() === $E::UNREACHABLE, $e?->getKind());
    $go['api'] = ['status' => 403, 'body' => json_encode(['error' => ['message' => 'Forbidden', 'errors' => [['reason' => 'forbidden']]]])];
    $e = $thrown(fn () => $gc->createEvent('alice@acme.test', $event));
    check('403 interdit -> acces refuse', $e !== null && $e->getKind() === $E::DENIED, $e?->getKind());
    $go['api'] = null;
    $go['token'] = ['status' => 400, 'body' => json_encode(['error' => 'invalid_grant', 'error_description' => 'Invalid email or User ID'])];
    $e = $thrown(fn () => (new PluginGlpisyncCalendarGoogleClient($key))->createEvent('inconnu@acme.test', $event));
    check('adresse inconnue du domaine -> compte introuvable', $e !== null && $e->getKind() === $E::MAILBOX_NOT_FOUND, $e?->getMessage());
    $go['token'] = ['status' => 401, 'body' => json_encode(['error' => 'unauthorized_client', 'error_description' => 'Client is unauthorized to retrieve access tokens using this method'])];
    $deleg = new PluginGlpisyncCalendarGoogleClient($key);
    $n = count($http);
    $e = $thrown(fn () => $deleg->createEvent('alice@acme.test', $event));
    check('delegation absente -> refus explique, avec l ID client', $e !== null && $e->getKind() === $E::DENIED && str_contains($e->getMessage(), '1234567890') && str_contains($e->getMessage(), 'calendar.events'), $e?->getMessage());
    $thrown(fn () => $deleg->createEvent('bob@acme.test', $event));
    check('refus memorise : pas de second appel a Google', count($http) === $n + 1, count($http) - $n);
    $e = $thrown(fn () => (new PluginGlpisyncCalendarGoogleClient(['client_email' => 'x@y', 'private_key' => 'pas une cle']))->createEvent('a@b', $event));
    check('cle illisible -> connexion a corriger', $e !== null && $e->getKind() === $E::CONFIG, $e?->getMessage());
    PluginGlpisyncCalendarHttp::$transport = fn () => throw new RuntimeException('aucun appel reseau attendu ici');

    echo "17. Configuration Outlook : choix de l'application\n";
    $DB->t['glpi_users'] = [
        ['id' => 2, 'name' => 'alice', 'realname' => 'Martin', 'firstname' => 'Alice', 'is_deleted' => 0, 'is_active' => 1],
        ['id' => 3, 'name' => 'bob', 'realname' => 'Durand', 'firstname' => 'Bob', 'is_deleted' => 0, 'is_active' => 1],
        ['id' => 4, 'name' => 'carl', 'realname' => 'Petit', 'firstname' => 'Carl', 'is_deleted' => 0, 'is_active' => 1],
    ];
    $DB->t['glpi_plugin_oauthsso_applications'] = [
        ['id' => 1, 'name' => 'SSO GLPI', 'provider' => 'GlpiPlugin\\Oauthsso\\Provider\\Azure', 'client_id' => 'cid-sso', 'client_secret' => 'enc:' . base64_encode('secret-sso'), 'tenant_id' => 'tenant-sso', 'is_active' => 1],
        ['id' => 2, 'name' => 'Google', 'provider' => 'GlpiPlugin\\Oauthsso\\Provider\\Google', 'client_id' => 'gid', 'client_secret' => 'x', 'tenant_id' => '', 'is_active' => 1],
        ['id' => 3, 'name' => 'Autre locataire', 'provider' => 'GlpiPlugin\\Oauthsso\\Provider\\Azure', 'client_id' => 'cid-autre', 'client_secret' => 'enc:' . base64_encode('secret-autre'), 'tenant_id' => 'tenant-autre', 'is_active' => 1],
        ['id' => 4, 'name' => 'Inactive', 'provider' => 'GlpiPlugin\\Oauthsso\\Provider\\Azure', 'client_id' => 'cid-off', 'client_secret' => 'x', 'tenant_id' => 't', 'is_active' => 0],
    ];
    resetStatics();
    $cfg = 'PluginGlpisyncCalendarConfig';
    $MS = 'microsoft';
    $GO = 'google';
    check('rien de saisi + OAuthSSO present : son application la plus recente est reprise', $cfg::getConnectionSettings()['client_id'] === 'cid-autre' && $cfg::getBlockingError($MS) === null, [$cfg::getConnectionSettings(), $cfg::getBlockingError($MS)]);
    check('connecteur Outlook', $cfg::getClient($MS) instanceof PluginGlpisyncCalendarGraphClient);
    $users = ['users_microsoft' => ['2', '3'], 'update' => '1'];
    $cfg::saveConfiguration($users + ['ms_source' => 'oauthsso:1']);
    check('autre application OAuthSSO selectionnable', $cfg::getConnectionSettings() === ['tenant_id' => 'tenant-sso', 'client_id' => 'cid-sso', 'client_secret' => 'secret-sso'], $cfg::getConnectionSettings());
    $cfg::saveConfiguration($users + ['ms_source' => 'oauthsso:4']);
    check('application OAuthSSO inactive : non selectionnable', $cfg::getConnectionSettings()['client_id'] === '', $cfg::getConnectionSettings());
    $errors = $cfg::saveConfiguration($users + ['ms_source' => 'own', 'tenant_id' => ' tenant-own ', 'client_id' => 'cid-own', 'client_secret' => 'secret-own']);
    check('application dediee enregistree', $errors === [] && $cfg::getConnectionSettings() === ['tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'client_secret' => 'secret-own'], $cfg::getConnectionSettings());
    $stored = Config::$store['plugin:glpisynccalendar'];
    check('secret chiffre en base, jamais en clair', str_starts_with($stored['client_secret'], 'enc:') && !str_contains(json_encode($stored), 'secret-own'), $stored);
    $cfg::saveConfiguration($users + ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'client_secret' => '']);
    check('secret laisse vide : conserve', $cfg::getConnectionSettings()['client_secret'] === 'secret-own');
    $cfg::saveConfiguration($users + ['ms_source' => 'own', 'tenant_id' => 'common', 'client_id' => 'cid-own']);
    check('locataire « common » refuse', str_contains((string) $cfg::getBlockingError($MS), 'common'), $cfg::getBlockingError($MS));
    $e = $thrown(fn () => $cfg::getClient($MS));
    check('pas de connecteur tant que la connexion est incomplete', $e !== null && $e->getKind() === $E::CONFIG);
    Plugin::$active['oauthsso'] = false;
    resetStatics();
    $cfg::saveConfiguration($users + ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own']);
    check('sans OAuthSSO : l application dediee suffit', $cfg::getBlockingError($MS) === null && $cfg::getConnectionSettings()['client_secret'] === 'secret-own', $cfg::getBlockingError($MS));
    Plugin::$active['oauthsso'] = true;
    resetStatics();

    echo "18. Configuration Google Workspace, en plus d'Outlook\n";
    check('Google pas encore renseigne, Outlook toujours utilisable', $cfg::getBlockingError($GO) !== null && $cfg::getBlockingError($MS) === null);
    $errors = $cfg::saveConfiguration($users + ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'google_key' => '{"pas":"une cle"}']);
    check('cle invalide refusee avec un message', count($errors) === 1 && $cfg::getBlockingError($GO) !== null, $errors);
    $errors = $cfg::saveConfiguration($users + ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'google_key' => json_encode($key)]);
    check('cle enregistree, chiffree', $errors === [] && $cfg::getBlockingError($GO) === null && str_starts_with(Config::$store['plugin:glpisynccalendar']['google_key'], 'enc:') && $cfg::getGoogleKey()['client_email'] === $key['client_email']);
    check('les deux connecteurs en meme temps', $cfg::getClient($GO) instanceof PluginGlpisyncCalendarGoogleClient && $cfg::getClient($MS) instanceof PluginGlpisyncCalendarGraphClient);
    $base = ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'update' => '1'];
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2', '3']]);
    check('cle laissee vide : conservee', $cfg::getGoogleKey()['client_id'] === '1234567890');

    echo "19. Deux agendas : un technicien par agenda\n";
    $DB->t[$C::TABLE_QUEUE] = [];
    $DB->update('glpi_tickettasks', ['begin' => '2099-02-01 09:00:00', 'end' => '2099-02-01 10:00:00', 'users_id_tech' => 3], ['id' => 11]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 11));
    check('bob encore dans Outlook : sa tache y est', count($agendas[$MS]->events['bob@acme.test']) === 1);
    $errors = $cfg::saveConfiguration($base + ['users_microsoft' => ['2'], 'users_google' => ['3']]);
    check('alice dans Outlook, bob dans Google Agenda', $errors === [] && PluginGlpisyncCalendarUserState::getAll() === [2 => $MS, 3 => $GO], PluginGlpisyncCalendarUserState::getAll());
    $ids = array_map('intval', array_column($DB->t[$C::TABLE_QUEUE], 'items_id'));
    check('changement d agenda : les taches a venir de bob repartent en file', $ids === [11], $ids);
    foreach ($agendas as $a) { $a->calls = []; }
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 11));
    check('rendez-vous deplace : cree dans Google Agenda, retire d Outlook', $r['status'] === 'success' && $agendas[$GO]->calls === ['create:bob@acme.test'] && $agendas[$MS]->calls === ['delete:bob@acme.test'] && count($agendas[$MS]->events['bob@acme.test']) === 0, [$agendas[$GO]->calls, $agendas[$MS]->calls]);
    $m = array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => (int) $x['items_id'] === 11));
    check('une seule correspondance, chez Google', count($m) === 1 && $m[0]['provider'] === $GO, $m);
    $DB->update('glpi_tickettasks', ['users_id_tech' => 2], ['id' => 11]);
    foreach ($agendas as $a) { $a->calls = []; }
    $svc->processQueueItem($row('upsert', 'TicketTask', 11));
    check('reattribution de bob (Google) a alice (Outlook)', $agendas[$MS]->calls === ['create:alice@acme.test'] && $agendas[$GO]->calls === ['delete:bob@acme.test'], [$agendas[$MS]->calls, $agendas[$GO]->calls]);
    $DB->update('glpi_tickettasks', ['users_id_tech' => 3], ['id' => 11]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 11));
    $without_google = new PluginGlpisyncCalendarSyncService(function (string $p) use ($agendas, $GO) {
        if ($p === $GO) { throw new PluginGlpisyncCalendarApiException('config', 'Google Agenda : non renseigne'); }
        return $agendas[$p];
    });
    $DB->update('glpi_tickettasks', ['users_id_tech' => 2], ['id' => 11]);
    $r = $without_google->processQueueItem($row('upsert', 'TicketTask', 11));
    $m = array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => (int) $x['items_id'] === 11));
    check('connexion Google retiree : la tache passe quand meme chez alice, ancienne correspondance oubliee', $r['status'] === 'success' && count($m) === 1 && $m[0]['provider'] === $MS, [$r, $m]);
    $DB->update('glpi_tickettasks', ['users_id_tech' => 3, 'end' => '2099-02-01 11:00:00'], ['id' => 11]);
    $r = $without_google->processQueueItem($row('upsert', 'TicketTask', 11));
    check('technicien Google sans connexion Google : en attente, rien de perdu', $r['status'] === 'deferred' && empty($r['unreachable']), $r);
    $errors = $cfg::saveConfiguration($base + ['users_microsoft' => ['2', '4'], 'users_google' => ['3', '4']]);
    check('coche dans les deux agendas : garde dans Outlook, et signale', count($errors) === 1 && PluginGlpisyncCalendarUserState::getProvider(4) === $MS, $errors);

    echo "20. Page de configuration\n";
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('deux blocs : Outlook et Google Agenda', str_contains($html, 'Outlook — Microsoft 365') && str_contains($html, 'Google Agenda — Google Workspace'));
    check('une liste de techniciens par agenda', Dropdown::$seen['users_microsoft'][1]['values'] === [2, 4] && Dropdown::$seen['users_google'][1]['values'] === [3] && Dropdown::$seen['users_microsoft'][1]['multiple'] === true, [Dropdown::$seen['users_microsoft'][1]['values'], Dropdown::$seen['users_google'][1]['values']]);
    check('un test de connexion par agenda', str_contains($html, "data-glpisync-action='test_connection' data-provider='microsoft'") && str_contains($html, "data-glpisync-action='test_connection' data-provider='google'"));
    check('applications OAuthSSO : toutes les Microsoft actives, ni Google ni inactive', str_contains($html, "<option value='oauthsso:1'") && str_contains($html, "<option value='oauthsso:3'") && !str_contains($html, "oauthsso:2'") && !str_contains($html, "oauthsso:4'") && str_contains($html, "<option value='own' selected>"));
    check('compte de service et ID client affiches, secrets jamais reaffiches', str_contains($html, 'glpi@projet.iam.gserviceaccount.com') && str_contains($html, '1234567890') && !str_contains($html, 'BEGIN PRIVATE KEY') && !str_contains($html, 'secret-own'));
    check('formulaire et actions vers le dossier reel du plugin', str_contains($html, "action='https://glpi.example.test/glpi/plugins/glpisynccalendar/front/config.form.php'") && str_contains($html, 'plugins/glpisynccalendar/ajax/action.php'));
    check('suivi : 3 techniciens avec leur agenda', substr_count($html, "data-glpisync-action='test_access'") === 3 && substr_count($html, '<td>Google Agenda</td>') === 1 && substr_count($html, '<td>Outlook</td>') === 2);
    check('pas d alerte pour un agenda renseigne', !str_contains($html, 'alert-warning'));
    Config::$store['plugin:glpisynccalendar']['google_key'] = '';
    resetStatics();
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('alerte si un technicien est dans un agenda non renseigne', substr_count($html, 'alert-warning') === 1 && str_contains($html, 'Google Agenda : la clé'));
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2']]);
    ob_start();
    $cfg::renderConfigForm();
    check('agenda non renseigne et sans technicien : pas d alerte', !str_contains(ob_get_clean(), 'alert-warning'));

    echo "21. Techniciens : ajout, retrait, taches a venir\n";
    $DB->t[$C::TABLE_QUEUE] = [];
    $DB->t['glpi_tickettasks'][] = ['id' => 20, 'tickets_id' => 55380, 'users_id_tech' => 4, 'begin' => '2020-01-01 09:00:00', 'end' => '2020-01-01 10:00:00'];
    $DB->t['glpi_tickettasks'][] = ['id' => 21, 'tickets_id' => 55380, 'users_id_tech' => 4, 'begin' => '2099-01-01 09:00:00', 'end' => '2099-01-01 10:00:00'];
    $DB->t['glpi_tickettasks'][] = ['id' => 22, 'tickets_id' => 55380, 'users_id_tech' => 4, 'begin' => null, 'end' => null];
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2', '4']]);
    $ids = array_map('intval', array_column($DB->t[$C::TABLE_QUEUE], 'items_id'));
    check('carl ajoute : seule sa tache a venir part en file', $ids === [21] && PluginGlpisyncCalendarUserState::getIds($MS) === [2, 4], $ids);
    $cfg::saveConfiguration($base);
    check('listes videes', PluginGlpisyncCalendarUserState::getAll() === []);

    // ======================================================================
    //  Sens retour (agenda -> GLPI) et corrections issues des recherches
    // ======================================================================
    $DB->missing = [];
    $DB->missing_fields = [];
    resetStatics();
    PluginGlpisyncCalendarHttp::$transport = fn () => throw new RuntimeException('aucun appel reseau attendu ici');
    $utc = new DateTimeZone('UTC');
    // Dates relatives à aujourd'hui : la période relue va d'hier à dans 60 jours.
    $local = fn (int $days, string $time) => date('Y-m-d', time() + 86400 * $days) . ' ' . $time;
    $toUtc = fn (string $l) => (new DateTimeImmutable($l))->setTimezone($utc)->format('Y-m-d\TH:i:s');
    $day = fn (int $days) => date('Y-m-d', time() + 86400 * $days);
    $setDirection = function (string $d) use ($cfg) { Config::$store['plugin:glpisynccalendar']['direction'] = $d; resetStatics(); };
    $planning = fn (int $id) => array_values(array_filter($DB->t['glpi_planningexternalevents'] ?? [], fn ($r) => (int) $r['id'] === $id))[0] ?? null;
    $taskRow = fn (int $id) => array_values(array_filter($DB->t['glpi_tickettasks'], fn ($r) => (int) $r['id'] === $id))[0] ?? null;
    $mapOf = fn (string $event_id) => array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($r) => (string) $r['event_id'] === $event_id))[0] ?? null;
    $inject = function () use ($agendas) { $p = new ReflectionProperty('PluginGlpisyncCalendarConfig', 'clients'); $p->setAccessible(true); $p->setValue(null, $agendas); };
    $pull = fn () => (new PluginGlpisyncCalendarPullService(fn (string $p) => $agendas[$p], $svc, $q))->run(microtime(true) + 30);
    $drain = function () use ($q, $svc, $cron, $DB, $C) {
        $DB->update($C::TABLE_QUEUE, ['next_try_at' => '2000-01-01 00:00:00'], []);
        return (new PluginGlpisyncCalendarQueueProcessor($q, $svc))->process($cron);
    };

    // Départ propre : alice dans Outlook, bob dans Google Agenda, agendas vides.
    foreach ([$C::TABLE_EVENTS, $C::TABLE_QUEUE, $C::TABLE_LOGS, 'glpi_planningexternalevents', 'glpi_tickettasks'] as $t) { $DB->t[$t] = []; }
    foreach ($agendas as $a) { $a->events = []; $a->calls = []; $a->fail = null; $a->unknown = []; }
    Config::$store['plugin:glpisynccalendar'] = ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'client_secret' => (new GLPIKey())->encrypt('secret-own'), 'google_key' => (new GLPIKey())->encrypt(json_encode($key))];
    resetStatics();
    PluginGlpisyncCalendarUserState::setAll([2 => $MS, 3 => $GO]);
    $DB->t['glpi_users'][0]['entities_id'] = 5;

    echo "23. Identifiant de connexion Microsoft different de l'adresse mail\n";
    $DB->t['glpi_users'][0]['name'] = 'a.martin@acme.test';     // identifiant GLPI repris du SSO (UPN)
    resetStatics();
    check('deux adresses a essayer : mail puis identifiant', PluginGlpisyncCalendarUserState::getMailboxes(2) === ['alice@acme.test', 'a.martin@acme.test'], PluginGlpisyncCalendarUserState::getMailboxes(2));
    $agendas[$MS]->unknown = ['alice@acme.test'];               // Microsoft ne connait que l'UPN
    $DB->t['glpi_tickettasks'][] = ['id' => 40, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>x</p>', 'begin' => $local(3, '09:00:00'), 'end' => $local(3, '10:00:00'), 'actiontime' => 3600];
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 40));
    check('boite introuvable par le mail : cree avec l identifiant', $r['status'] === 'success' && $agendas[$MS]->calls === ['create:alice@acme.test', 'create:a.martin@acme.test'] && $mapOf('EV' . $agendas[$MS]->n)['mailbox'] === 'a.martin@acme.test', $agendas[$MS]->calls);
    check('adresse retenue pour la suite', PluginGlpisyncCalendarUserState::getMailboxes(2)[0] === 'a.martin@acme.test' && $cfg::getUserMailbox(2) === 'a.martin@acme.test');
    $DB->t['glpi_tickettasks'][] = ['id' => 41, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>y</p>', 'begin' => $local(4, '09:00:00'), 'end' => $local(4, '10:00:00'), 'actiontime' => 3600];
    $agendas[$MS]->calls = [];
    $svc->processQueueItem($row('upsert', 'TicketTask', 41));
    check('tache suivante : directement la bonne adresse', $agendas[$MS]->calls === ['create:a.martin@acme.test'], $agendas[$MS]->calls);
    $DB->update('glpi_tickettasks', ['end' => $local(3, '10:30:00')], ['id' => 40]);
    $agendas[$MS]->calls = [];
    $svc->processQueueItem($row('upsert', 'TicketTask', 40));
    check('mise a jour sans recreation', $agendas[$MS]->calls === ['update:a.martin@acme.test'], $agendas[$MS]->calls);
    $agendas[$MS]->unknown = ['alice@acme.test', 'a.martin@acme.test'];
    $DB->t['glpi_tickettasks'][] = ['id' => 42, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>z</p>', 'begin' => $local(5, '09:00:00'), 'end' => $local(5, '10:00:00'), 'actiontime' => 3600];
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 42));
    check('aucune adresse ne repond : erreur claire', $r['status'] === 'error' && str_contains($r['message'], 'introuvable'), $r);
    $agendas[$MS]->unknown = ['alice@acme.test'];
    $DB->delete('glpi_tickettasks', ['id' => 42]);

    echo "24. Sens par defaut : rien ne revient de l'agenda\n";
    check('sens par defaut = GLPI vers agenda', $cfg::getDirection() === 'push' && $cfg::isPushEnabled() && !$cfg::isPullEnabled());
    $agendas[$MS]->addRemote('a.martin@acme.test', 'R1', 'Reunion client', $toUtc($local(2, '14:00:00')), $toUtc($local(2, '15:00:00')));
    $before = count($DB->t['glpi_planningexternalevents']);
    $agendas[$MS]->calls = [];
    $DB->t[$C::TABLE_QUEUE] = [];
    $inject();
    PluginGlpisyncCalendarCronTask::cronProcessQueue(new CronTask());
    check('action automatique : aucun agenda lu, rien d importe', !in_array('list:a.martin@acme.test', $agendas[$MS]->calls, true) && count($DB->t['glpi_planningexternalevents']) === $before, $agendas[$MS]->calls);

    echo "25. Agenda -> GLPI : import\n";
    $setDirection('pull');
    check('sens agenda vers GLPI', !$cfg::isPushEnabled() && $cfg::isPullEnabled());
    $agendas[$MS]->addRemote('a.martin@acme.test', 'R2', '', $day(6), $day(7), true, 'Paris', 'Salon');   // journee entiere, sans titre
    $agendas[$GO]->addRemote('bob@acme.test', 'G1', 'Visite fournisseur', $toUtc($local(1, '10:00:00')), $toUtc($local(1, '11:30:00')));
    $stats = $pull();
    check('3 rendez-vous importes (2 Outlook, 1 Google), 2 agendas lus', $stats['imported'] === 3 && $stats['users'] === 2 && $stats['errors'] === 0, $stats);
    $m = $mapOf('R1');
    $ev = $planning((int) $m['items_id']);
    check('evenement de planning GLPI du technicien, aux bonnes heures locales', $ev['name'] === 'Reunion client' && (int) $ev['users_id'] === 2 && $ev['begin'] === $local(2, '14:00:00') && $ev['end'] === $local(2, '15:00:00') && (int) $ev['entities_id'] === 5, $ev);
    check('correspondance : venu de l agenda', $m['origin'] === 'in' && $m['provider'] === $MS && $m['mailbox'] === 'a.martin@acme.test' && $m['itemtype'] === 'PlanningExternalEvent', $m);
    $ev = $planning((int) $mapOf('R2')['items_id']);
    check('journee entiere : de minuit a minuit, sans decalage ; titre de remplacement ; lieu', $ev['begin'] === $day(6) . ' 00:00:00' && $ev['end'] === $day(7) . ' 00:00:00' && $ev['name'] === '(Sans titre)' && str_contains($ev['text'], 'Paris') && str_contains($ev['text'], 'Salon'), $ev);
    check('Google : importe pour bob', (int) $planning((int) $mapOf('G1')['items_id'])['users_id'] === 3 && $mapOf('G1')['provider'] === $GO);
    check('taches GLPI deja envoyees : pas reimportees comme rendez-vous', count($DB->t['glpi_planningexternalevents']) === 3);
    check('import : rien n est mis en file (pas de boucle)', $DB->t[$C::TABLE_QUEUE] === [], $DB->t[$C::TABLE_QUEUE]);
    $stats = $pull();
    check('second passage : rien a faire', $stats['imported'] === 0 && $stats['updated'] === 0 && $stats['removed'] === 0 && count($DB->t['glpi_planningexternalevents']) === 3, $stats);
    $agendas[$MS]->addRemote('a.martin@acme.test', 'ORPHELIN', '[GLPI] Ticket 1 - perdu', $toUtc($local(8, '09:00:00')), $toUtc($local(8, '10:00:00')));
    $pull();
    check('rendez-vous GLPI sans correspondance : jamais importe en doublon', $mapOf('ORPHELIN') === null && count($DB->t['glpi_planningexternalevents']) === 3);

    echo "26. Agenda -> GLPI : modification et suppression dans l'agenda\n";
    $agendas[$MS]->addRemote('a.martin@acme.test', 'R1', 'Reunion client (reportee)', $toUtc($local(2, '16:00:00')), $toUtc($local(2, '17:00:00')), false, '', 'Salle 4');
    $stats = $pull();
    $ev = $planning((int) $mapOf('R1')['items_id']);
    check('deplace et renomme dans l agenda : GLPI suit', $stats['updated'] === 1 && $ev['name'] === 'Reunion client (reportee)' && $ev['begin'] === $local(2, '16:00:00'), [$stats, $ev]);
    $gone = (int) $mapOf('G1')['items_id'];
    unset($agendas[$GO]->events['bob@acme.test']['G1']);
    $stats = $pull();
    check('supprime dans l agenda : retire de GLPI', $stats['removed'] === 1 && $planning($gone) === null && $mapOf('G1') === null, $stats);
    check('toujours rien en file', $DB->t[$C::TABLE_QUEUE] === []);

    echo "27. Agenda -> GLPI seul : GLPI n'ecrit rien dans l'agenda\n";
    $r1 = (int) $mapOf('R1')['items_id'];
    $e = new PlanningExternalEvent();
    $e->update(['id' => $r1, 'name' => 'Modifie dans GLPI']);
    check('modification GLPI notee dans la file', count($DB->t[$C::TABLE_QUEUE]) === 1);
    $agendas[$MS]->calls = [];
    $stats = $drain();
    check('non envoyee a l agenda', $agendas[$MS]->calls === [] && $stats['ignored'] === 1, [$agendas[$MS]->calls, $stats]);
    $pull();
    check('l agenda fait foi : la copie GLPI est remise d aplomb', $planning($r1)['name'] === 'Reunion client (reportee)', $planning($r1));
    $e = new PlanningExternalEvent();
    $e->delete(['id' => $r1], true);
    $agendas[$MS]->calls = [];
    $drain();
    check('supprime dans GLPI : rien n est supprime dans l agenda', isset($agendas[$MS]->events['a.martin@acme.test']['R1']) && !in_array('delete:a.martin@acme.test', $agendas[$MS]->calls, true), $agendas[$MS]->calls);
    $pull();
    check('et le rendez-vous revient dans GLPI', $mapOf('R1') !== null && $planning((int) $mapOf('R1')['items_id'])['name'] === 'Reunion client (reportee)');
    $DB->t['glpi_tickettasks'][] = ['id' => 43, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>t</p>', 'begin' => $local(9, '09:00:00'), 'end' => $local(9, '10:00:00'), 'actiontime' => 3600];
    $q->enqueue('upsert', 'TicketTask', 43);
    $agendas[$MS]->calls = [];
    $stats = $drain();
    check('nouvelle tache GLPI : pas envoyee dans ce sens', $agendas[$MS]->calls === [] && $stats['ignored'] === 1, $agendas[$MS]->calls);

    echo "28. Les deux sens : tache de ticket deplacee dans l'agenda\n";
    $setDirection('both');
    check('les deux sens actifs', $cfg::isPushEnabled() && $cfg::isPullEnabled());
    $q->enqueue('upsert', 'TicketTask', 43);
    $drain();
    $m43 = array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => $x['itemtype'] === 'TicketTask' && (int) $x['items_id'] === 43))[0];
    check('tache envoyee, correspondance « venue de GLPI »', $m43['origin'] === 'out' && isset($agendas[$MS]->events['a.martin@acme.test'][$m43['event_id']]));
    $pull();
    check('lecture de l agenda : la tache n est pas importee une seconde fois, rien ne change', (int) $taskRow(43)['actiontime'] === 3600 && $taskRow(43)['begin'] === $local(9, '09:00:00') && $DB->t[$C::TABLE_QUEUE] === []);
    $agendas[$MS]->events['a.martin@acme.test'][$m43['event_id']]['start'] = $toUtc($local(9, '14:00:00'));
    $agendas[$MS]->events['a.martin@acme.test'][$m43['event_id']]['end'] = $toUtc($local(9, '16:00:00'));
    $agendas[$MS]->calls = [];
    $stats = $pull();
    $t = $taskRow(43);
    check('deplacee dans Outlook : dates de la tache GLPI mises a jour', $stats['updated'] === 1 && $t['begin'] === $local(9, '14:00:00') && $t['end'] === $local(9, '16:00:00'), [$stats, $t]);
    check('duree de la tache recalculee par GLPI (1 h -> 2 h), sans notification', (int) $t['actiontime'] === 7200 && TicketTask::$last_input['_disablenotif'] === true && TicketTask::$last_input['tickets_id'] === 55380 && TicketTask::$last_input['users_id_tech'] === 2, [$t['actiontime'], TicketTask::$last_input]);
    check('pas de renvoi vers l agenda (pas de boucle)', $DB->t[$C::TABLE_QUEUE] === [] && !in_array('update:a.martin@acme.test', $agendas[$MS]->calls, true), [$DB->t[$C::TABLE_QUEUE], $agendas[$MS]->calls]);
    $q->enqueue('upsert', 'TicketTask', 43);
    $agendas[$MS]->calls = [];
    $drain();
    check('meme remise en file : l agenda est deja a jour, aucun appel', $agendas[$MS]->calls === [], $agendas[$MS]->calls);
    $stats = $pull();
    check('passage suivant : stable', $stats['updated'] === 0 && $taskRow(43)['begin'] === $local(9, '14:00:00'), $stats);

    echo "29. Les deux sens : priorite a GLPI, suppression dans l'agenda\n";
    $tt = new TicketTask();
    $tt->update(['id' => 43, 'plan' => ['begin' => $local(10, '08:00:00'), 'end' => $local(10, '09:00:00')], 'users_id_tech' => 2]);
    check('modification GLPI en attente d envoi', $q->isPending('TicketTask', 43));
    $pull();
    check('lecture de l agenda avant l envoi : la modification GLPI n est pas ecrasee', $taskRow(43)['begin'] === $local(10, '08:00:00'));
    $drain();
    check('puis envoyee : l agenda suit GLPI', $agendas[$MS]->events['a.martin@acme.test'][$m43['event_id']]['start'] === $toUtc($local(10, '08:00:00')));
    unset($agendas[$MS]->events['a.martin@acme.test'][$m43['event_id']]);
    $stats = $pull();
    check('supprime dans l agenda, envoye il y a un instant : on attend (delai de grace)', $DB->t[$C::TABLE_QUEUE] === [] && $taskRow(43) !== null, $DB->t[$C::TABLE_QUEUE]);
    $DB->update($C::TABLE_EVENTS, ['date_mod' => date('Y-m-d H:i:s', time() - 3600)], ['itemtype' => 'TicketTask', 'items_id' => 43]);
    $pull();
    check('delai passe : la tache est remise en file', $q->isPending('TicketTask', 43) && $taskRow(43) !== null);
    $agendas[$MS]->calls = [];
    $drain();
    $m43b = array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => $x['itemtype'] === 'TicketTask' && (int) $x['items_id'] === 43))[0];
    check('rendez-vous recree dans l agenda, la tache GLPI n a pas bouge', $agendas[$MS]->calls === ['update:a.martin@acme.test', 'create:a.martin@acme.test'] && isset($agendas[$MS]->events['a.martin@acme.test'][$m43b['event_id']]) && $taskRow(43)['begin'] === $local(10, '08:00:00'), $agendas[$MS]->calls);
    $agendas[$MS]->events['a.martin@acme.test'][$m43b['event_id']]['all_day'] = true;
    $agendas[$MS]->events['a.martin@acme.test'][$m43b['event_id']]['start'] = $day(10);
    $agendas[$MS]->events['a.martin@acme.test'][$m43b['event_id']]['end'] = $day(11);
    $pull();
    check('passee en « journee entiere » dans l agenda : la tache garde ses heures', $taskRow(43)['begin'] === $local(10, '08:00:00'));

    echo "30. Les deux sens : rendez-vous d'agenda modifie dans GLPI\n";
    $r1 = (int) $mapOf('R1')['items_id'];
    $e = new PlanningExternalEvent();
    $e->update(['id' => $r1, 'name' => 'Renomme dans GLPI', 'plan' => ['begin' => $local(2, '17:00:00'), 'end' => $local(2, '18:00:00')]]);
    $agendas[$MS]->calls = [];
    $drain();
    $remote = $agendas[$MS]->events['a.martin@acme.test']['R1'];
    check('objet et dates reportes dans l agenda, sans recreer ni toucher au contenu', $agendas[$MS]->calls === ['fields:a.martin@acme.test'] && $remote['subject'] === 'Renomme dans GLPI' && $remote['start'] === $toUtc($local(2, '17:00:00')) && $remote['preview'] === 'Salle 4', [$agendas[$MS]->calls, $remote]);
    $stats = $pull();
    check('lecture suivante : stable, pas d aller-retour', $stats['updated'] === 0 && $planning($r1)['name'] === 'Renomme dans GLPI' && $DB->t[$C::TABLE_QUEUE] === [], $stats);
    $e = new PlanningExternalEvent();
    $e->update(['id' => $r1, 'text' => '<p>note interne</p>']);
    $agendas[$MS]->calls = [];
    $drain();
    check('seule la description GLPI change : rien n est envoye', $agendas[$MS]->calls === [], $agendas[$MS]->calls);
    $r2 = (int) $mapOf('R2')['items_id'];
    $e = new PlanningExternalEvent();
    $e->update(['id' => $r2, 'name' => 'Salon pro']);
    $drain();
    $remote = $agendas[$MS]->events['a.martin@acme.test']['R2'];
    check('journee entiere renommee dans GLPI : reste une journee entiere', $remote['all_day'] === true && $remote['start'] === $day(6) && $remote['end'] === $day(7) && $remote['subject'] === 'Salon pro', $remote);
    $e = new PlanningExternalEvent();
    $e->delete(['id' => $r2], true);
    $drain();
    check('supprime dans GLPI : toujours dans l agenda (il y a ete cree)', isset($agendas[$MS]->events['a.martin@acme.test']['R2']));
    $pull();
    check('et il revient dans GLPI', $mapOf('R2') !== null && $planning((int) $mapOf('R2')['items_id']) !== null);
    unset($agendas[$MS]->events['a.martin@acme.test']['R1']);
    $e = new PlanningExternalEvent();
    $e->update(['id' => $r1, 'name' => 'Encore renomme']);
    $drain();
    check('supprime entre-temps dans l agenda : la copie GLPI part aussi', $planning($r1) === null && $mapOf('R1') === null);

    echo "31. Evenement de planning cree dans GLPI, en sens « les deux »\n";
    $e = new PlanningExternalEvent();
    $pid = $e->add(['name' => 'Astreinte', 'users_id' => 2, 'plan' => ['begin' => $local(12, '09:00:00'), 'end' => $local(12, '12:00:00')]]);
    $drain();
    $mp = array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => $x['itemtype'] === 'PlanningExternalEvent' && (int) $x['items_id'] === $pid))[0];
    check('envoye dans l agenda avec le prefixe GLPI', $mp['origin'] === 'out' && $agendas[$MS]->events['a.martin@acme.test'][$mp['event_id']]['subject'] === '[GLPI] Astreinte');
    $n = count($DB->t['glpi_planningexternalevents']);
    $pull();
    check('pas reimporte en double', count($DB->t['glpi_planningexternalevents']) === $n);
    $agendas[$MS]->events['a.martin@acme.test'][$mp['event_id']]['start'] = $toUtc($local(12, '10:00:00'));
    $pull();
    check('deplace dans l agenda : ses dates suivent dans GLPI, son nom ne change pas', $planning($pid)['begin'] === $local(12, '10:00:00') && $planning($pid)['name'] === 'Astreinte', $planning($pid));

    echo "32. Lecture des agendas : pannes et refus\n";
    $agendas[$GO]->fail = new PluginGlpisyncCalendarApiException($E::DENIED, 'delegation refusee', 401);
    $stats = $pull();
    check('agenda de bob refuse : note sur bob, alice traitee quand meme', $stats['errors'] === 1 && $stats['users'] === 1 && $status(3) === $C::STATUS_ERROR && $status(2) === $C::STATUS_OK, [$stats, $status(3)]);
    $agendas[$GO]->fail = null;
    $agendas[$MS]->fail = new PluginGlpisyncCalendarApiException($E::UNREACHABLE, 'injoignable');
    $n = count($DB->t['glpi_planningexternalevents']);
    $stats = $pull();
    check('Microsoft en panne : on s arrete, rien n est retire de GLPI', $stats['errors'] === 1 && $stats['users'] === 0 && count($DB->t['glpi_planningexternalevents']) === $n, $stats);
    $agendas[$MS]->fail = null;
    $stats = $pull();
    check('retour a la normale', $stats['errors'] === 0 && $stats['users'] === 2 && $status(3) === $C::STATUS_OK, $stats);
    $stats = (new PluginGlpisyncCalendarPullService(fn (string $p) => $agendas[$p], $svc, $q))->run(microtime(true) - 1);
    check('temps ecoule : rien n est commence', $stats['users'] === 0);

    echo "33. Action automatique complete, en sens « les deux »\n";
    $agendas[$GO]->addRemote('bob@acme.test', 'G2', 'Point hebdo', $toUtc($local(1, '09:00:00')), $toUtc($local(1, '09:30:00')));
    $DB->t['glpi_tickettasks'][] = ['id' => 44, 'tickets_id' => 55380, 'users_id_tech' => 3, 'content' => '<p>g</p>', 'begin' => $local(13, '09:00:00'), 'end' => $local(13, '10:00:00'), 'actiontime' => 3600];
    $q->enqueue('upsert', 'TicketTask', 44);
    $DB->update($C::TABLE_QUEUE, ['next_try_at' => '2000-01-01 00:00:00'], []);
    $inject();
    $c = new CronTask();
    $code = PluginGlpisyncCalendarCronTask::cronProcessQueue($c);
    check('un passage : la tache part chez Google, le rendez-vous Google arrive dans GLPI', $code === 1 && $mapOf('G2') !== null && count(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => $x['itemtype'] === 'TicketTask' && (int) $x['items_id'] === 44 && $x['provider'] === $GO)) === 1, [$code, $c->logs]);
    check('journal du passage : les deux sens', count($c->logs) === 1 && str_contains($c->logs[0], 'Vers l’agenda : 1 traités') && str_contains($c->logs[0], '1 importés'), $c->logs);
    $c = new CronTask();
    check('passage suivant : rien a signaler', PluginGlpisyncCalendarCronTask::cronProcessQueue($c) === 0 && $c->logs === [], $c->logs);
    resetStatics();

    echo "34. Connecteur Outlook : lecture de l'agenda (faux Microsoft)\n";
    $http = [];
    $pages = [
        ['value' => [
            ['id' => 'A1', 'subject' => '  Reunion  ', 'bodyPreview' => 'Ordre du jour', 'start' => ['dateTime' => '2026-11-20T08:00:00.0000000', 'timeZone' => 'UTC'], 'end' => ['dateTime' => '2026-11-20T09:00:00.0000000', 'timeZone' => 'UTC'], 'isAllDay' => false, 'isCancelled' => false, 'responseStatus' => ['response' => 'accepted'], 'location' => ['displayName' => 'Salle 2']],
            ['id' => 'A2', 'subject' => 'Annule', 'start' => ['dateTime' => '2026-11-20T10:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T11:00:00.0000000'], 'isCancelled' => true],
            ['id' => 'A3', 'subject' => 'Refuse', 'start' => ['dateTime' => '2026-11-20T10:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T11:00:00.0000000'], 'responseStatus' => ['response' => 'declined']],
        ], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/users/x/calendarView?$skip=100'],
        ['value' => [
            ['id' => 'A4', 'subject' => 'Conges', 'start' => ['dateTime' => '2026-11-23T00:00:00.0000000'], 'end' => ['dateTime' => '2026-11-25T00:00:00.0000000'], 'isAllDay' => true],
        ], '@odata.nextLink' => 'https://ailleurs.example/vol-de-jeton'],
    ];
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) use (&$http, &$pages, $jwt) {
        $http[] = [$method, $url, $headers, $body];
        if (str_contains($url, 'login.microsoftonline.com')) {
            return ['status' => 200, 'body' => json_encode(['access_token' => $jwt(['roles' => ['Calendars.ReadWrite']]), 'expires_in' => 3600])];
        }
        if ($method === 'GET') { return ['status' => 200, 'body' => json_encode(array_shift($pages) ?? ['value' => []])]; }
        return ['status' => 200, 'body' => json_encode(['id' => 'A1'])];
    };
    $g = new PluginGlpisyncCalendarGraphClient($settings);
    $list = $g->listEvents('alice@acme.test', '2026-11-19T00:00:00', '2027-01-18T00:00:00');
    check('periode demandee en UTC, sur la vue calendrier de la boite', str_starts_with($http[1][1], 'https://graph.microsoft.com/v1.0/users/alice%40acme.test/calendarView?startDateTime=2026-11-19T00:00:00Z&endDateTime=2027-01-18T00:00:00Z') && in_array('Prefer: outlook.timezone="UTC"', $http[1][2], true), $http[1]);
    check('2 rendez-vous gardes : annule et refuse ecartes', array_column($list, 'id') === ['A1', 'A4'], array_column($list, 'id'));
    check('rendez-vous normalise', $list[0] === ['id' => 'A1', 'subject' => 'Reunion', 'all_day' => false, 'start' => '2026-11-20T08:00:00', 'end' => '2026-11-20T09:00:00', 'preview' => 'Ordre du jour', 'location' => 'Salle 2', 'private' => false], $list[0]);
    check('journee entiere : des dates, fin exclue', $list[1]['all_day'] === true && $list[1]['start'] === '2026-11-23' && $list[1]['end'] === '2026-11-25', $list[1]);
    check('page suivante lue chez Microsoft, jamais ailleurs', count($http) === 3 && $http[2][1] === 'https://graph.microsoft.com/v1.0/users/x/calendarView?$skip=100', array_column($http, 1));
    $g->updateEventFields('alice@acme.test', 'A1', ['subject' => 'Nouveau', 'all_day' => false, 'start' => '2026-11-20T10:00:00', 'end' => '2026-11-20T11:00:00']);
    $sent = json_decode($http[3][3], true);
    check('modification d un rendez-vous d agenda : objet et dates seulement, pas de contenu', $http[3][0] === 'PATCH' && $sent === ['subject' => 'Nouveau', 'start' => ['dateTime' => '2026-11-20T10:00:00', 'timeZone' => 'UTC'], 'end' => ['dateTime' => '2026-11-20T11:00:00', 'timeZone' => 'UTC'], 'isAllDay' => false], $sent);
    $g->updateEventFields('alice@acme.test', 'A4', ['subject' => 'Conges', 'all_day' => true, 'start' => '2026-11-23', 'end' => '2026-11-25']);
    $sent = json_decode($http[4][3], true);
    check('journee entiere : de minuit a minuit', $sent['isAllDay'] === true && $sent['start']['dateTime'] === '2026-11-23T00:00:00' && $sent['end']['dateTime'] === '2026-11-25T00:00:00', $sent);

    echo "35. Connecteur Google Agenda : lecture de l'agenda (faux Google)\n";
    $http = [];
    $gpages = [
        ['items' => [
            ['id' => 'g1', 'status' => 'confirmed', 'summary' => 'Visite', 'description' => '<b>Prevoir</b> badge &amp; EPI', 'location' => 'Metz', 'start' => ['dateTime' => '2026-11-20T09:00:00+01:00'], 'end' => ['dateTime' => '2026-11-20T10:30:00+01:00']],
            ['id' => 'g2', 'status' => 'cancelled'],
            ['id' => 'g3', 'summary' => 'Bureau', 'eventType' => 'workingLocation', 'start' => ['date' => '2026-11-20'], 'end' => ['date' => '2026-11-21']],
            ['id' => 'g4', 'summary' => 'Invitation refusee', 'start' => ['dateTime' => '2026-11-20T14:00:00Z'], 'end' => ['dateTime' => '2026-11-20T15:00:00Z'], 'attendees' => [['email' => 'x@y', 'responseStatus' => 'accepted'], ['self' => true, 'responseStatus' => 'declined']]],
        ], 'nextPageToken' => 'suite'],
        ['items' => [
            ['id' => 'g5', 'summary' => 'Formation', 'start' => ['date' => '2026-11-24'], 'end' => ['date' => '2026-11-26']],
        ]],
    ];
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) use (&$http, &$gpages) {
        $http[] = [$method, $url, $headers, $body];
        if ($url === 'https://oauth2.googleapis.com/token') { return ['status' => 200, 'body' => json_encode(['access_token' => 'tok', 'expires_in' => 3600])]; }
        if ($method === 'GET') { return ['status' => 200, 'body' => json_encode(array_shift($gpages) ?? ['items' => []])]; }
        return ['status' => 200, 'body' => json_encode(['id' => 'g1'])];
    };
    $gc = new PluginGlpisyncCalendarGoogleClient($key);
    $list = $gc->listEvents('bob@acme.test', '2026-11-19T00:00:00', '2027-01-18T00:00:00');
    parse_str((string) parse_url($http[1][1], PHP_URL_QUERY), $qs);
    check('periode et developpement des series demandes', str_starts_with($http[1][1], 'https://www.googleapis.com/calendar/v3/calendars/primary/events?') && $qs === ['timeMin' => '2026-11-19T00:00:00Z', 'timeMax' => '2027-01-18T00:00:00Z', 'singleEvents' => 'true', 'orderBy' => 'startTime', 'maxResults' => '250'], $qs);
    check('2 rendez-vous gardes : annule, lieu de travail et refuse ecartes', array_column($list, 'id') === ['g1', 'g5'], array_column($list, 'id'));
    check('heure locale de Google ramenee en UTC, description en texte', $list[0] === ['id' => 'g1', 'subject' => 'Visite', 'all_day' => false, 'start' => '2026-11-20T08:00:00', 'end' => '2026-11-20T09:30:00', 'preview' => 'Prevoir badge & EPI', 'location' => 'Metz', 'private' => false], $list[0]);
    check('journee entiere', $list[1]['all_day'] === true && $list[1]['start'] === '2026-11-24' && $list[1]['end'] === '2026-11-26', $list[1]);
    check('page suivante demandee avec le jeton de page', count($http) === 3 && str_contains($http[2][1], 'pageToken=suite'), array_column($http, 1));
    $gc->updateEventFields('bob@acme.test', 'g1', ['subject' => 'Visite 2', 'all_day' => false, 'start' => '2026-11-20T09:00:00', 'end' => '2026-11-20T10:00:00']);
    $sent = json_decode($http[3][3], true);
    check('modification : resume et heures, sans description', $http[3][0] === 'PATCH' && $sent === ['summary' => 'Visite 2', 'start' => ['dateTime' => '2026-11-20T09:00:00Z', 'date' => null], 'end' => ['dateTime' => '2026-11-20T10:00:00Z', 'date' => null]], $sent);
    $gc->updateEventFields('bob@acme.test', 'g5', ['subject' => 'Formation', 'all_day' => true, 'start' => '2026-11-24', 'end' => '2026-11-26']);
    $sent = json_decode($http[4][3], true);
    check('journee entiere : dates seules', $sent['start'] === ['date' => '2026-11-24', 'dateTime' => null] && $sent['end'] === ['date' => '2026-11-26', 'dateTime' => null], $sent);
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) {
        return ['status' => 400, 'body' => json_encode(['error' => 'invalid_grant', 'error_description' => 'Not a valid email.'])];
    };
    $e = $thrown(fn () => (new PluginGlpisyncCalendarGoogleClient($key))->testAccess('nul@acme.test'));
    check('« Not a valid email » -> compte introuvable', $e !== null && $e->getKind() === $E::MAILBOX_NOT_FOUND, $e?->getKind());
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) {
        return ['status' => 403, 'body' => json_encode(['error' => 'admin_policy_enforced'])];
    };
    $e = $thrown(fn () => (new PluginGlpisyncCalendarGoogleClient($key))->testAccess('bob@acme.test'));
    check('regle d administration Google -> refus explique, 24 h', $e !== null && $e->getKind() === $E::DENIED && str_contains($e->getMessage(), 'Gérer la délégation au niveau du domaine') && str_contains($e->getMessage(), '24 heures'), $e?->getMessage());
    PluginGlpisyncCalendarHttp::$transport = fn () => throw new RuntimeException('aucun appel reseau attendu ici');

    echo "36. Page de configuration : sens de synchronisation\n";
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('trois sens proposes, le sens enregistre est selectionne', str_contains($html, "<option value='push'>") && str_contains($html, "<option value='pull'>") && str_contains($html, "<option value='both' selected>") && str_contains($html, 'Les deux sens'));
    check('adresse affichee : celle qui a repondu', str_contains($html, 'a.martin@acme.test'));
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2'], 'users_google' => ['3'], 'direction' => 'pull']);
    check('sens enregistre', $cfg::getDirection() === 'pull');
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2'], 'users_google' => ['3'], 'direction' => 'n importe quoi']);
    check('valeur inconnue : retour au sens par defaut', $cfg::getDirection() === 'push');

    echo "37. Base absente ou incomplete\n";
    $DB->missing_fields = [$C::TABLE_USERS . '.provider', $C::TABLE_USERS . '.mailbox', $C::TABLE_EVENTS . '.origin'];
    $DB->t[$C::TABLE_USERS] = [['id' => 900, 'users_id' => 2, 'last_sync_at' => null, 'last_error' => null]];
    $DB->t[$C::TABLE_EVENTS] = [['id' => 901, 'itemtype' => 'TicketTask', 'items_id' => 43, 'users_id' => 2, 'provider' => 'microsoft', 'mailbox' => 'a.martin@acme.test', 'event_id' => 'X', 'hash' => 'h']];
    $DB->sql = [];
    resetStatics();
    $n = count($DB->t[$C::TABLE_QUEUE]);
    PluginGlpisyncCalendarHookHandler::onChange($task);
    check('premiere tache enregistree : notee dans la file, rien de manque', count($DB->t[$C::TABLE_QUEUE]) === $n + 1);
    check('et les 3 colonnes manquantes sont ajoutees a ce moment-la', count($DB->sql) === 3 && str_contains(implode(' ', $DB->sql), 'ADD `provider`') && str_contains(implode(' ', $DB->sql), 'ADD `mailbox`') && str_contains(implode(' ', $DB->sql), 'ADD `origin`') && $cfg::isInstalled(), $DB->sql);
    check('donnees existantes gardees : technicien dans Outlook, rendez-vous « venu de GLPI »', PluginGlpisyncCalendarUserState::getAll() === [2 => $MS] && $DB->t[$C::TABLE_EVENTS][0]['origin'] === 'out', [$DB->t[$C::TABLE_EVENTS][0]]);
    PluginGlpisyncCalendarCronTask::cronProcessQueue(new CronTask());
    check('colonnes ajoutees une seule fois', count($DB->sql) === 3);

    $DB->missing = [$C::TABLE_QUEUE, $C::TABLE_USERS, $C::TABLE_EVENTS, $C::TABLE_LOGS];
    $DB->sql = [];
    resetStatics();
    $n = count($DB->t[$C::TABLE_QUEUE]);
    PluginGlpisyncCalendarHookHandler::onChange($task);
    check('tables absentes : hooks sans effet', count($DB->t[$C::TABLE_QUEUE]) === $n);
    check('tables absentes : action automatique sans effet ni requete', PluginGlpisyncCalendarCronTask::cronProcessQueue(new CronTask()) === 0 && $DB->sql === []);
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('page : invite a reinstaller, rien d autre', str_contains($html, 'réinstallez') && !str_contains($html, '<form'));
    check('enregistrement refuse proprement', count($cfg::saveConfiguration(['update' => '1'])) === 1);

    // ======================================================================
    //  Aide de configuration
    // ======================================================================
    $DB->missing = [];
    $DB->missing_fields = [];
    $DB->t[$C::TABLE_USERS] = [];
    $DB->t[$C::TABLE_EVENTS] = [];
    Config::$store['plugin:glpisynccalendar'] = ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'client_secret' => (new GLPIKey())->encrypt('secret-own'), 'google_key' => (new GLPIKey())->encrypt(json_encode($key))];
    resetStatics();
    PluginGlpisyncCalendarUserState::setAll([2 => $MS]);
    $H = 'PluginGlpisyncCalendarHelp';
    $api = fn (string $kind, string $msg, int $code = 0) => new PluginGlpisyncCalendarApiException($kind, $msg, $code);
    $paneOf = function (string $html, string $key): string {
        $start = strpos($html, "id='glpisync-doc-pane-" . $key . "'");
        if ($start === false) { return ''; }
        $next = strpos($html, "<div class='tab-pane fade", $start);
        $end = strpos($html, "<div class='modal-footer'>", $start);
        return substr($html, $start, ($next === false ? ($end === false ? strlen($html) : $end) : $next) - $start);
    };

    echo "38. Aide : page allegee, bouton et fenetres\n";
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('paragraphes denses retires', !str_contains($html, 'Une application dédiée sépare la connexion') && !str_contains($html, 'Elle ouvre tous les calendriers') && !str_contains($html, 'Dans Google Cloud : activez'));
    check('plus aucune phrase d aide dans les blocs', !str_contains($html, 'Utilisez une application Entra dédiée') && !str_contains($html, 'form-hint') && !str_contains($html, 'card-subtitle'));
    check('application dediee choisie : ses champs sont affiches', str_contains($html, "<div data-glpisync-source='own'>"));
    check('deux boutons « Comment configurer ? » avec l icone d aide', substr_count($html, "<i class='ti ti-help me-1'></i>Comment configurer ?") === 3 && str_contains($html, "data-bs-target='#glpisync-doc' data-glpisync-doc-open='microsoft'") && str_contains($html, "data-bs-target='#glpisync-doc' data-glpisync-doc-open='google'"));
    check('fenetres hors du formulaire', strpos($html, "id='glpisync-doc'") > strpos($html, '</form>'));
    check('fenetre Bootstrap native, fermeture', str_contains($html, "class='modal-dialog modal-xl modal-dialog-scrollable' style=") && substr_count($html, "data-bs-dismiss='modal'") === 2);

    $own = $paneOf($html, 'own');
    $sso = $paneOf($html, 'oauthsso');
    $ms = $own . $sso;
    check('Microsoft : deux onglets', str_contains($html, "data-glpisync-doc-tab='own'") && str_contains($html, "data-glpisync-doc-tab='oauthsso'"));
    $titles = fn (string $h) => array_map('html_entity_decode', preg_match_all("~<h4 class='mt-4 mb-2'>(.*?)</h4>~", $h, $m) ? $m[1] : []);
    check('application dediee : 8 sections numerotees', array_map(fn ($t) => (int) $t, $titles($own)) === [1, 2, 3, 4, 5, 6, 7, 8], $titles($own));
    check('application OAuthSSO : 8 sections numerotees', array_map(fn ($t) => (int) $t, $titles($sso)) === [1, 2, 3, 4, 5, 6, 7, 8], $titles($sso));
    check('dediee : creation, permission d APPLICATION, consentement, secret (Valeur)', str_contains($own, 'Nouvelle inscription') && str_contains($own, 'Autorisations d’application') && str_contains($own, '<code>Calendars.ReadWrite</code>') && str_contains($own, 'consentement d’administrateur') && str_contains($own, '<strong>Valeur</strong>'), $titles($own));
    check('dediee : tableau des 3 champs', substr_count($own, '<tr><td>') === 3 && str_contains($own, 'ID d’application (client)') && str_contains($own, 'ID de l’annuaire (locataire)') && str_contains($own, 'GUID'));
    check('OAuthSSO : ID client reel a chercher dans Entra, droits AJOUTES, rien a saisir', str_contains($sso, '<code>cid-sso</code>') && str_contains($sso, '<code>cid-autre</code>') && !str_contains($sso, 'cid-off') && str_contains($sso, 'AJOUTE') && str_contains($sso, 'Aucun autre champ à remplir') && str_contains($sso, '<code>common</code>'), substr($sso, 0, 300));
    check('OAuthSSO : pas de creation de secret', str_contains($sso, 'Secret : rien à créer') && !str_contains($sso, 'Nouveau secret client.'));
    check('les deux onglets Outlook renvoient vers l onglet « limiter l acces »', str_contains($own, "data-glpisync-doc-goto='scope'") && str_contains($sso, "data-glpisync-doc-goto='scope'") && !str_contains($ms, 'New-ManagementRoleAssignment'));
    foreach (['aadsts7000222', 'aadsts7000215', 'aadsts700016', 'denied', 'mailbox'] as $item) {
        check("erreurs courantes repliables : $item dans les deux onglets", substr_count($ms, "data-glpisync-help-item='$item'") === 2 && str_contains($ms, "id='glpisync-help-ms-own-errors-$item'") && str_contains($ms, "id='glpisync-help-ms-oauthsso-errors-$item'"));
    }
    check('identifiants uniques dans la page', (function () use ($html) { preg_match_all("~ id='([^']+)'~", $html, $m); return count($m[1]) === count(array_unique($m[1])); })());

    $go = $paneOf($html, 'google');
    check('Google : 9 sections numerotees', array_map(fn ($t) => (int) $t, $titles($go)) === [1, 2, 3, 4, 5, 6, 7, 8, 9], $titles($go));
    check('Google : API, compte de service, cle JSON, delegation avec le bon chemin, portee, 24 h', str_contains($go, 'Google Calendar API') && str_contains($go, 'Créer un compte de service') && str_contains($go, 'iam.disableServiceAccountKeyCreation') && str_contains($go, 'Gérer la délégation au niveau du domaine') && str_contains($go, '<code>https://www.googleapis.com/auth/calendar.events</code>') && str_contains($go, '24 heures'));
    check('Google : ID client enregistre rappele', str_contains($go, '<code>1234567890</code>'));
    foreach (['delegation', 'policy', 'account', 'key', 'clock', 'api'] as $item) {
        check("Google, erreurs courantes : $item", str_contains($go, "data-glpisync-help-item='$item'"));
    }
    check('script : lien « Voir la solution » et ouverture au bon endroit', str_contains($html, '"solution":"Voir la solution"') && str_contains($html, 'data-glpisync-help-open') && str_contains($html, 'shown.bs.modal'));

    $cfg::saveConfiguration(['ms_source' => 'oauthsso:1', 'users_microsoft' => ['2']] + $base);
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('application OAuthSSO choisie : les champs de la dediee sont masques', str_contains($html, "<div data-glpisync-source='own' style='display:none'>"));
    Plugin::$active['oauthsso'] = false;
    resetStatics();
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('sans OAuthSSO : l onglet l explique, sans tableau', str_contains($html, 'Aucune application Microsoft active dans OAuthSSO') && !str_contains($html, 'ID client à chercher dans Entra'));
    Plugin::$active['oauthsso'] = true;
    Config::$store['plugin:glpisynccalendar']['google_key'] = '';
    resetStatics();
    ob_start();
    $cfg::renderConfigForm();
    $go = $paneOf(ob_get_clean(), 'google');
    check('Google sans cle enregistree : explique ou trouver le numero', str_contains($go, '<code>client_id</code>') && !str_contains($go, '1234567890'));

    echo "39. Erreur d'un test -> paragraphe d'aide\n";
    $cases = [
        [$MS, $api('config', 'Microsoft refuse l’application [401] : AADSTS7000222: The provided client secret keys for app are expired.', 401), 'aadsts7000222'],
        [$MS, $api('config', 'Microsoft refuse l’application [401] : AADSTS7000215: Invalid client secret provided.', 401), 'aadsts7000215'],
        [$MS, $api('config', 'Microsoft refuse l’application [400] : AADSTS700016: Application with identifier x was not found.', 400), 'aadsts700016'],
        [$MS, $api('config', 'Microsoft refuse l’application [400] : AADSTS90002: Tenant x not found.', 400), 'aadsts700016'],
        [$MS, $api('config', 'Microsoft refuse l’application [400] : AADSTS50034: autre', 400), 'errors'],
        [$MS, $api('denied', 'Microsoft refuse l’accès au calendrier', 403), 'denied'],
        [$MS, $api('mailbox_not_found', 'Aucune boîte Microsoft 365', 404), 'mailbox'],
        [$MS, $api('config', 'Outlook : l’application Microsoft n’est pas renseignée'), 'start'],
        [$MS, $api('unreachable', 'Microsoft indisponible', 503), null],
        [$MS, $api('rejected', 'Microsoft Graph [400] autre', 400), 'errors'],
        [$GO, $api('denied', 'Google refuse la délégation : dans la console…', 401), 'delegation'],
        [$GO, $api('denied', 'Google refuse l’accès à l’agenda de x : Google Calendar API has not been used', 403), 'api'],
        [$GO, $api('mailbox_not_found', 'Aucun compte Google Workspace', 400), 'account'],
        [$GO, $api('config', 'Google refuse la clé du compte de service [400] : Invalid JWT Signature..', 400), 'key'],
        [$GO, $api('config', 'Clé privée du compte de service Google illisible'), 'key'],
        [$GO, $api('config', 'Google refuse la clé [400] : Invalid JWT: Token must be a short-lived token', 400), 'clock'],
        [$GO, $api('config', 'Google Agenda : la clé du compte de service n’est pas renseignée.'), 'start'],
        [$GO, $api('unreachable', 'Google indisponible'), null],
    ];
    foreach ($cases as [$provider, $error, $expected]) {
        $got = $H::itemForError($provider, $error);
        check(sprintf('%s : %s -> %s', $provider, mb_substr($error->getMessage(), 0, 60), var_export($expected, true)), $got === $expected, $got);
    }

    echo "40. Application rappelee dans le message du test\n";
    Config::$store['plugin:glpisynccalendar']['ms_source'] = 'own';
    resetStatics();
    check('application dediee', $cfg::describeMicrosoftApplication() === 'Application utilisée : cid-own (application dédiée).', $cfg::describeMicrosoftApplication());
    Config::$store['plugin:glpisynccalendar']['ms_source'] = 'oauthsso:1';
    resetStatics();
    check('application d OAuthSSO, avec son nom', $cfg::describeMicrosoftApplication() === 'Application utilisée : cid-sso (application d’OAuthSSO « SSO GLPI »).', $cfg::describeMicrosoftApplication());
    Config::$store['plugin:glpisynccalendar'] = ['ms_source' => 'own'];
    resetStatics();
    check('rien de renseigne : pas de rappel', $cfg::describeMicrosoftApplication() === '');

    // ======================================================================
    //  Rendez-vous privés, invitation par e-mail, sortie de liste sans suppression
    // ======================================================================
    $IN = 'invite';
    $CFG_GLPI['use_notifications'] = 1;
    $CFG_GLPI['notifications_mailing'] = 1;
    $mails = [];
    PluginGlpisyncCalendarInviteClient::$sender = function (array $mail) use (&$mails) { $mails[] = $mail; };
    $invite = new PluginGlpisyncCalendarInviteClient();
    $factory = fn (string $p) => $p === $IN ? $invite : $agendas[$p];
    $svc = new PluginGlpisyncCalendarSyncService($factory);
    $pull = fn () => (new PluginGlpisyncCalendarPullService($factory, $svc, $q))->run(microtime(true) + 30);
    $drain = function () use ($q, $svc, $cron, $DB, $C) {
        $DB->update($C::TABLE_QUEUE, ['next_try_at' => '2000-01-01 00:00:00'], []);
        return (new PluginGlpisyncCalendarQueueProcessor($q, $svc))->process($cron);
    };
    $reset = function () use ($DB, $C, $agendas, &$mails, $key) {
        foreach ([$C::TABLE_EVENTS, $C::TABLE_QUEUE, $C::TABLE_LOGS, $C::TABLE_USERS, 'glpi_planningexternalevents', 'glpi_tickettasks'] as $t) { $DB->t[$t] = []; }
        foreach ($agendas as $a) { $a->events = []; $a->calls = []; $a->fail = null; $a->unknown = []; }
        $mails = [];
        Config::$store['plugin:glpisynccalendar'] = ['ms_source' => 'own', 'tenant_id' => 'tenant-own', 'client_id' => 'cid-own', 'client_secret' => (new GLPIKey())->encrypt('secret-own'), 'google_key' => (new GLPIKey())->encrypt(json_encode($key))];
        Plugin::$active['rp'] = true;
        resetStatics();
    };
    $ics = function (string $text): array {
        $props = [];
        foreach (explode("\r\n", str_replace("\r\n ", '', $text)) as $line) {
            if ($line === '') { continue; }
            [$name, $value] = explode(':', $line, 2);
            $props[explode(';', $name)[0]][] = $value;
        }
        return $props;
    };
    $DB->t['glpi_users'][0]['name'] = 'alice';

    echo "41. Technicien sorti des listes : rien n'est efface\n";
    $reset();
    PluginGlpisyncCalendarUserState::setAll([2 => $MS, 3 => $MS]);
    $DB->t['glpi_tickettasks'][] = ['id' => 50, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>a</p>', 'begin' => $local(3, '09:00:00'), 'end' => $local(3, '10:00:00'), 'actiontime' => 3600];
    $svc->processQueueItem($row('upsert', 'TicketTask', 50));
    $id50 = $mapOf('EV' . $agendas[$MS]->n)['event_id'];
    PluginGlpisyncCalendarUserState::setAll([3 => $MS]);
    $DB->update('glpi_tickettasks', ['begin' => $local(4, '09:00:00'), 'end' => $local(4, '10:00:00')], ['id' => 50]);
    $agendas[$MS]->calls = [];
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 50));
    check('tache modifiee apres la sortie : aucun appel, rendez-vous conserve tel quel', $r['status'] === 'ignored' && $agendas[$MS]->calls === [] && $agendas[$MS]->events['alice@acme.test'][$id50]['start'] === $toUtc($local(3, '09:00:00')) && $mapOf($id50) !== null, [$r, $agendas[$MS]->calls]);
    PluginGlpisyncCalendarUserState::setAll([2 => $MS, 3 => $MS]);
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 50));
    check('technicien remis dans la liste : le meme rendez-vous est mis a jour, pas de doublon', $r['status'] === 'success' && count($agendas[$MS]->events['alice@acme.test']) === 1 && $agendas[$MS]->events['alice@acme.test'][$id50]['start'] === $toUtc($local(4, '09:00:00')));
    PluginGlpisyncCalendarUserState::setAll([3 => $MS]);
    $DB->update('glpi_tickettasks', ['users_id_tech' => 3], ['id' => 50]);
    $agendas[$MS]->calls = [];
    $svc->processQueueItem($row('upsert', 'TicketTask', 50));
    check('reattribuee a un autre technicien : retiree chez l ancien, meme sorti de la liste', $agendas[$MS]->calls === ['create:bob@acme.test', 'delete:alice@acme.test'], $agendas[$MS]->calls);
    PluginGlpisyncCalendarUserState::setAll([]);
    $DB->delete('glpi_tickettasks', ['id' => 50]);
    $svc->processQueueItem($row('delete', 'TicketTask', 50));
    check('tache supprimee : rendez-vous retire, meme sans technicien dans les listes', count($agendas[$MS]->events['bob@acme.test']) === 0 && $DB->t[$C::TABLE_EVENTS] === []);
    $DB->t['glpi_tickettasks'][] = ['id' => 51, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '', 'begin' => $local(3, '09:00:00'), 'end' => $local(3, '10:00:00')];
    $DB->t['glpi_tickettasks'][] = ['id' => 52, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '', 'begin' => $local(3, '09:00:00'), 'end' => $local(3, '10:00:00')];
    PluginGlpisyncCalendarUserState::setAll([2 => $MS]);
    $agendas[$MS]->calls = [];
    $svc->processQueueItem($row('upsert', 'TicketTask', 51));
    $svc->processQueueItem($row('upsert', 'TicketTask', 52));
    check('deux taches au meme moment : deux rendez-vous, aucun n est retire', count($agendas[$MS]->events['alice@acme.test']) === 2 && !in_array('delete:alice@acme.test', $agendas[$MS]->calls, true));

    echo "42. Rendez-vous prives\n";
    $reset();
    PluginGlpisyncCalendarUserState::setAll([2 => $MS]);
    $setDirection('both');
    check('reglage par defaut : occupe, contenu masque', $cfg::getPrivateMode() === 'busy');
    $agendas[$MS]->addRemote('alice@acme.test', 'P1', 'Rendez-vous medecin', $toUtc($local(2, '14:00:00')), $toUtc($local(2, '15:00:00')), false, 'Cabinet du Dr X', 'Apporter la carte vitale');
    $agendas[$MS]->events['alice@acme.test']['P1']['private'] = true;
    $agendas[$MS]->addRemote('alice@acme.test', 'N1', 'Reunion equipe', $toUtc($local(2, '10:00:00')), $toUtc($local(2, '11:00:00')));
    $stats = $pull();
    $p1 = $planning((int) $mapOf('P1')['items_id']);
    check('prive : seul le creneau arrive dans GLPI', $stats['imported'] === 2 && $p1['name'] === 'Privé' && $p1['begin'] === $local(2, '14:00:00') && !str_contains(json_encode($p1, JSON_UNESCAPED_UNICODE), 'medecin') && !str_contains(json_encode($p1, JSON_UNESCAPED_UNICODE), 'Dr X') && !str_contains(json_encode($p1, JSON_UNESCAPED_UNICODE), 'vitale'), $p1);
    check('non prive : importe normalement', $planning((int) $mapOf('N1')['items_id'])['name'] === 'Reunion equipe' && (int) $mapOf('N1')['private'] === 0 && (int) $mapOf('P1')['private'] === 1);
    $e = new PlanningExternalEvent();
    $e->update(['id' => (int) $p1['id'], 'name' => 'Modifie dans GLPI']);
    $agendas[$MS]->calls = [];
    $drain();
    check('copie privee modifiee dans GLPI : rien n est envoye a l agenda, son vrai titre est intact', !in_array('fields:alice@acme.test', $agendas[$MS]->calls, true) && $agendas[$MS]->events['alice@acme.test']['P1']['subject'] === 'Rendez-vous medecin', $agendas[$MS]->calls);
    $pull();
    check('et la copie GLPI redevient « Privé »', $planning((int) $p1['id'])['name'] === 'Privé');
    $agendas[$MS]->events['alice@acme.test']['P1']['start'] = $toUtc($local(2, '16:00:00'));
    $agendas[$MS]->events['alice@acme.test']['P1']['end'] = $toUtc($local(2, '17:00:00'));
    $pull();
    check('deplace dans l agenda : le creneau suit, toujours masque', $planning((int) $p1['id'])['begin'] === $local(2, '16:00:00') && $planning((int) $p1['id'])['name'] === 'Privé');
    Config::$store['plugin:glpisynccalendar']['private_events'] = 'skip';
    resetStatics();
    $stats = $pull();
    check('reglage « ne pas importer » : la copie est retiree de GLPI, pas de l agenda', $stats['removed'] === 1 && $mapOf('P1') === null && $planning((int) $p1['id']) === null && isset($agendas[$MS]->events['alice@acme.test']['P1']) && $mapOf('N1') !== null, $stats);
    Config::$store['plugin:glpisynccalendar']['private_events'] = 'full';
    resetStatics();
    $pull();
    $p1 = $planning((int) $mapOf('P1')['items_id']);
    check('reglage « tout importer » : titre et contenu visibles', $p1['name'] === 'Rendez-vous medecin' && str_contains($p1['text'], 'Dr X') && (int) $mapOf('P1')['private'] === 0, $p1);
    Config::$store['plugin:glpisynccalendar']['private_events'] = 'busy';
    resetStatics();
    $pull();
    check('retour a « occupe » : de nouveau masque', $planning((int) $mapOf('P1')['items_id'])['name'] === 'Privé' && (int) $mapOf('P1')['private'] === 1);
    $DB->t['glpi_tickettasks'][] = ['id' => 53, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>t</p>', 'begin' => $local(5, '09:00:00'), 'end' => $local(5, '10:00:00'), 'actiontime' => 3600];
    $svc->processQueueItem($row('upsert', 'TicketTask', 53));
    $m53 = array_values(array_filter($DB->t[$C::TABLE_EVENTS], fn ($x) => $x['itemtype'] === 'TicketTask'))[0];
    $agendas[$MS]->events['alice@acme.test'][$m53['event_id']]['private'] = true;
    $n = count($DB->t['glpi_planningexternalevents']);
    $pull();
    check('tache GLPI marquee privee dans l agenda : reste une tache, rien n est importe', count($DB->t['glpi_planningexternalevents']) === $n && $taskRow(53) !== null);
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2'], 'private_events' => 'skip']);
    check('reglage enregistre depuis la page', $cfg::getPrivateMode() === 'skip');
    $cfg::saveConfiguration($base + ['users_microsoft' => ['2'], 'private_events' => 'nimporte']);
    check('valeur inconnue : retour a « occupe »', $cfg::getPrivateMode() === 'busy');

    echo "43. Connecteurs : marque « prive » lue dans l'agenda\n";
    $http = [];
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) use (&$http, $jwt) {
        $http[] = [$method, $url];
        if (str_contains($url, 'login.microsoftonline.com')) { return ['status' => 200, 'body' => json_encode(['access_token' => $jwt(['roles' => ['Calendars.ReadWrite']]), 'expires_in' => 3600])]; }
        $ev = fn ($id, $s) => ['id' => $id, 'subject' => $id, 'start' => ['dateTime' => '2026-11-20T08:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T09:00:00.0000000'], 'sensitivity' => $s];
        return ['status' => 200, 'body' => json_encode(['value' => [$ev('a', 'normal'), $ev('b', 'private'), $ev('c', 'personal'), $ev('d', 'confidential'), ['id' => 'e', 'subject' => 'e', 'start' => ['dateTime' => '2026-11-20T08:00:00.0000000'], 'end' => ['dateTime' => '2026-11-20T09:00:00.0000000']]]])];
    };
    $list = (new PluginGlpisyncCalendarGraphClient($settings))->listEvents('alice@acme.test', '2026-11-19T00:00:00', '2027-01-18T00:00:00');
    check('Outlook : prive, personnel et confidentiel reconnus', array_column($list, 'private', 'id') === ['a' => false, 'b' => true, 'c' => true, 'd' => true, 'e' => false] && str_contains($http[1][1], ',sensitivity'), array_column($list, 'private', 'id'));
    PluginGlpisyncCalendarHttp::$transport = function ($method, $url, $headers, $body) {
        if ($url === 'https://oauth2.googleapis.com/token') { return ['status' => 200, 'body' => json_encode(['access_token' => 'tok', 'expires_in' => 3600])]; }
        $ev = fn ($id, $v) => ['id' => $id, 'summary' => $id, 'start' => ['dateTime' => '2026-11-20T09:00:00Z'], 'end' => ['dateTime' => '2026-11-20T10:00:00Z']] + ($v === null ? [] : ['visibility' => $v]);
        return ['status' => 200, 'body' => json_encode(['items' => [$ev('a', null), $ev('b', 'private'), $ev('c', 'confidential'), $ev('d', 'public'), $ev('e', 'default')]])];
    };
    $list = (new PluginGlpisyncCalendarGoogleClient($key))->listEvents('bob@acme.test', '2026-11-19T00:00:00', '2027-01-18T00:00:00');
    check('Google Agenda : prive et confidentiel reconnus', array_column($list, 'private', 'id') === ['a' => false, 'b' => true, 'c' => true, 'd' => false, 'e' => false], array_column($list, 'private', 'id'));
    PluginGlpisyncCalendarHttp::$transport = fn () => throw new RuntimeException('aucun appel reseau attendu ici');

    echo "44. Invitation par e-mail\n";
    $reset();
    PluginGlpisyncCalendarUserState::setAll([2 => $IN, 3 => $MS]);
    $DB->t['glpi_tickettasks'][] = ['id' => 60, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '<p>Remplacer le disque ; tester, valider</p>', 'begin' => $local(3, '09:00:00'), 'end' => $local(3, '11:00:00'), 'actiontime' => 7200];
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    check('une invitation envoyee, aucun appel aux agendas', $r['status'] === 'success' && count($mails) === 1 && $agendas[$MS]->calls === [] && $agendas[$GO]->calls === [], [$r, count($mails)]);
    $m = $mails[0];
    $v = $ics($m['ics']);
    check('mail : destinataire, objet, invitation', $m['to'] === 'alice@acme.test' && $m['subject'] === '[GLPI] Ticket 55380 - Intervention SAV : NAS <1>' && $m['method'] === 'REQUEST', $m['subject']);
    check('invitation : methode, dates UTC, objet', $v['METHOD'] === ['REQUEST'] && $v['DTSTART'] === [str_replace(['-', ':'], '', $toUtc($local(3, '09:00:00'))) . 'Z'] && $v['DTEND'] === [str_replace(['-', ':'], '', $toUtc($local(3, '11:00:00'))) . 'Z'] && $v['SUMMARY'] === ['[GLPI] Ticket 55380 - Intervention SAV : NAS <1>'] && $v['STATUS'] === ['CONFIRMED'], $v);
    check('participant = le technicien, sans demande de reponse ; organisateur = GLPI', str_contains(str_replace("\r\n ", '', $m['ics']), 'RSVP=FALSE:mailto:alice@acme.test') && $v['ORGANIZER'] === ['mailto:noreply@glpi.test'], $v['ORGANIZER']);
    check('description : texte echappe, lien de signature et lien du ticket', str_contains($v['DESCRIPTION'][0], 'Remplacer le disque \\; tester\\, valider') && str_contains($v['DESCRIPTION'][0], 'Faire signer le rapport et les bons de livraison : https://glpi.example.test/glpi/plugins/rp/front/mobile.php?id=55380&k=abc') && str_contains($v['DESCRIPTION'][0], 'ticket.form.php?id=55380') && str_contains($v['X-ALT-DESC'][0], '<a href='), $v['DESCRIPTION']);
    check('format : lignes de 75 octets au plus, fins de ligne CRLF', max(array_map('strlen', explode("\r\n", $m['ics']))) <= 75 && !preg_match("/(?<!\r)\n/", $m['ics']) && str_ends_with($m['ics'], "END:VCALENDAR\r\n"), max(array_map('strlen', explode("\r\n", $m['ics']))));
    check('corps du mail : HTML avec liens, et version texte', str_contains($m['html'], '<a href=') && str_contains($m['text'], 'Client : ACME') && !str_contains($m['text'], '<p>') && !str_contains($m['text'], '<a '), $m['text']);
    $map = $DB->t[$C::TABLE_EVENTS][0];
    $uid = $v['UID'][0];
    check('correspondance : methode invitation', $map['provider'] === $IN && $map['mailbox'] === 'alice@acme.test' && str_contains($map['event_id'], $uid));
    $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    check('rien n a change : aucun nouveau mail', count($mails) === 1);
    $DB->update('glpi_tickettasks', ['begin' => $local(3, '14:00:00'), 'end' => $local(3, '15:00:00')], ['id' => 60]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    $v2 = $ics($mails[1]['ics']);
    check('tache modifiee : la MEME invitation est renvoyee (meme UID, version au moins egale)', count($mails) === 2 && $v2['UID'] === [$uid] && $v2['METHOD'] === ['REQUEST'] && (int) $v2['SEQUENCE'][0] >= (int) $v['SEQUENCE'][0] && $v2['DTSTART'] === [str_replace(['-', ':'], '', $toUtc($local(3, '14:00:00'))) . 'Z'], [$v2['UID'], $v2['SEQUENCE']]);
    check('une seule correspondance, toujours', count($DB->t[$C::TABLE_EVENTS]) === 1);
    $DB->update('glpi_tickettasks', ['users_id_tech' => 3], ['id' => 60]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    $v3 = $ics($mails[2]['ics']);
    check('reattribuee a un technicien Outlook : annulation envoyee a l ancien, rendez-vous cree chez le nouveau', count($mails) === 3 && $mails[2]['method'] === 'CANCEL' && $mails[2]['to'] === 'alice@acme.test' && $v3['UID'] === [$uid] && $v3['STATUS'] === ['CANCELLED'] && str_starts_with($mails[2]['subject'], 'Annulé : ') && count($agendas[$MS]->events['bob@acme.test']) === 1, [$mails[2]['method'], $v3['UID']]);
    check('annulation : avec les dernieres dates envoyees', $v3['DTSTART'] === $v2['DTSTART'] && !isset($v3['DESCRIPTION']));
    $DB->update('glpi_tickettasks', ['users_id_tech' => 2], ['id' => 60]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    check('retour au technicien par invitation : nouvelle invitation, retire d Outlook', count($mails) === 4 && $mails[3]['method'] === 'REQUEST' && count($agendas[$MS]->events['bob@acme.test']) === 0);
    $DB->update('glpi_tickettasks', ['begin' => null, 'end' => null], ['id' => 60]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    check('tache deplanifiee : annulation', count($mails) === 5 && $mails[4]['method'] === 'CANCEL' && $DB->t[$C::TABLE_EVENTS] === []);
    $DB->update('glpi_tickettasks', ['begin' => $local(6, '09:00:00'), 'end' => $local(6, '10:00:00')], ['id' => 60]);
    $svc->processQueueItem($row('upsert', 'TicketTask', 60));
    $DB->delete('glpi_tickettasks', ['id' => 60]);
    $svc->processQueueItem($row('delete', 'TicketTask', 60));
    check('tache supprimee : annulation', count($mails) === 7 && $mails[6]['method'] === 'CANCEL');

    $setDirection('pull');
    $DB->t['glpi_tickettasks'][] = ['id' => 61, 'tickets_id' => 55380, 'users_id_tech' => 2, 'content' => '', 'begin' => $local(7, '09:00:00'), 'end' => $local(7, '10:00:00')];
    $DB->t['glpi_tickettasks'][] = ['id' => 62, 'tickets_id' => 55380, 'users_id_tech' => 3, 'content' => '', 'begin' => $local(7, '09:00:00'), 'end' => $local(7, '10:00:00')];
    $svc->processQueueItem($row('upsert', 'TicketTask', 61));
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 62));
    check('sens « Agenda → GLPI » : l invitation part quand meme, l ecriture directe non', count($mails) === 8 && $r['status'] === 'ignored' && count($agendas[$MS]->events['bob@acme.test'] ?? []) === 0, [count($mails), $r]);
    foreach ($agendas as $a) { $a->calls = []; }
    $stats = $pull();
    check('lecture des agendas : le technicien par invitation n est pas lu', $stats['users'] === 1 && $agendas[$MS]->calls === ['list:bob@acme.test'], [$stats, $agendas[$MS]->calls]);
    $setDirection('push');

    PluginGlpisyncCalendarInviteClient::$sender = function (array $mail) { throw new PluginGlpisyncCalendarApiException('unreachable', 'Invitation non envoyée à ' . $mail['to'] . ' : connexion refusée.'); };
    $DB->update('glpi_tickettasks', ['end' => $local(7, '11:00:00')], ['id' => 61]);
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 61));
    check('messagerie en panne : l invitation attend et repartira seule', $r['status'] === 'deferred' && $r['retry_in'] === 300, $r);
    PluginGlpisyncCalendarInviteClient::$sender = function (array $mail) use (&$mails) { $mails[] = $mail; };
    $n = count($mails);
    $r = $svc->processQueueItem($row('upsert', 'TicketTask', 61));
    check('messagerie revenue : mise a jour envoyee', $r['status'] === 'success' && count($mails) === $n + 1);
    $CFG_GLPI['notifications_mailing'] = 0;
    resetStatics();
    $DB->update('glpi_tickettasks', ['end' => $local(7, '12:00:00')], ['id' => 61]);
    $r = (new PluginGlpisyncCalendarSyncService())->processQueueItem($row('upsert', 'TicketTask', 61));
    check('envoi de mails desactive dans GLPI : en attente, avec l explication', $r['status'] === 'deferred' && str_contains($r['message'], 'Configuration > Notifications') && str_contains((string) $cfg::getBlockingError($IN), 'désactivé'), $r);
    $CFG_GLPI['notifications_mailing'] = 1;
    resetStatics();
    check('messagerie active : methode prete', $cfg::getBlockingError($IN) === null && $cfg::getClient($IN) instanceof PluginGlpisyncCalendarInviteClient);
    check('verification de la messagerie : adresse d expedition', str_contains($invite->testConnection(), 'noreply@glpi.test'));
    $n = count($mails);
    $msg = $invite->testAccess('alice@acme.test');
    $vt = $ics($mails[$n]['ics']);
    check('invitation de test : un quart d heure, clairement nommee', count($mails) === $n + 1 && str_contains($mails[$n]['subject'], 'Invitation de test') && (strtotime($vt['DTEND'][0]) - strtotime($vt['DTSTART'][0])) === 900 && str_contains($msg, 'alice@acme.test'), $vt['DTSTART']);
    check('long objet accentue : coupe sans casser un caractere', (function () use ($invite, &$mails, $ics) {
        $n = count($mails);
        $invite->createEvent('alice@acme.test', ['subject' => str_repeat('Dépannage éléctrique à Évry, ', 6), 'body_html' => '<p>é</p>', 'start' => '2026-11-20T08:00:00', 'end' => '2026-11-20T09:00:00']);
        $raw = $mails[$n]['ics'];
        return max(array_map('strlen', explode("\r\n", $raw))) <= 75 && mb_check_encoding($raw, 'UTF-8') && $ics($raw)['SUMMARY'][0] === str_replace(',', '\\,', str_repeat('Dépannage éléctrique à Évry, ', 6));
    })());

    echo "45. Aide et erreurs de l'invitation\n";
    check('messagerie non configuree -> paragraphe « mail »', $H::itemForError($IN, $api('config', 'Invitation : l’envoi de mails est désactivé')) === 'mail');
    check('invitation non envoyee -> paragraphe « smtp »', $H::itemForError($IN, $api('unreachable', 'Invitation non envoyée')) === 'smtp');
    check('panne Microsoft : toujours sans lien d aide', $H::itemForError($MS, $api('unreachable', 'x', 503)) === null);

    echo "46. Page de reglages en blocs\n";
    $reset();
    PluginGlpisyncCalendarUserState::setAll([2 => $MS, 3 => $IN]);
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    $pos = fn (string $needle) => strpos($html, $needle);
    check('trois parties, dans l ordre', $pos('1. Ce qui est synchronisé') !== false && $pos('1. Ce qui est synchronisé') < $pos('2. Comment GLPI atteint l’agenda des techniciens') && $pos('2. Comment GLPI atteint') < $pos('3. Suivi'));
    $cards = preg_match_all("~<h3 class='card-title'>(.*?)</h3>~", $html, $mm) ? $mm[1] : [];
    check('six blocs titres', $cards === ['Sens de synchronisation', 'Rendez-vous privés', 'Outlook — Microsoft 365', 'Google Agenda — Google Workspace', 'Invitation par e-mail', 'Suivi'], $cards);
    check('reglage des rendez-vous prives : trois valeurs, « occupe » selectionne', str_contains($html, "name='private_events'") && str_contains($html, "<option value='busy' selected>") && str_contains($html, "<option value='skip'>") && str_contains($html, "<option value='full'>"));
    check('chaque methode dit combien de techniciens elle sert', substr_count($html, '1 technicien(s)') === 2 && substr_count($html, 'Non utilisée') === 1);
    check('une liste de techniciens par methode', Dropdown::$seen['users_microsoft'][1]['values'] === [2] && Dropdown::$seen['users_invite'][1]['values'] === [3] && Dropdown::$seen['users_google'][1]['values'] === []);
    check('invitation : expediteur affiche, verification, aide', str_contains($html, 'Expéditeur des invitations : <strong>noreply@glpi.test</strong>') && str_contains($html, "data-glpisync-action='test_connection' data-provider='invite'") && str_contains($html, "data-glpisync-doc-open='invite'") && str_contains($html, "id='glpisync-doc-pane-invite'"));
    check('trois boutons d aide, une seule fenetre', substr_count($html, "<i class='ti ti-help me-1'></i>Comment configurer ?") === 3 && substr_count($html, "class='modal fade'") === 1);
    check('suivi : methode de chaque technicien, bouton adapte a l invitation', str_contains($html, '<td>Invitation</td>') && str_contains($html, '<td>Outlook</td>') && substr_count($html, 'Envoyer une invitation de test</button>') === 1 && substr_count($html, 'Tester l’accès</button>') === 1);
    check('identifiants uniques dans la page', (function () use ($html) { preg_match_all("~ id='([^']+)'~", $html, $m); return count($m[1]) === count(array_unique($m[1])); })());
    check('un seul formulaire, les fenetres d aide en dehors', substr_count($html, '<form') === 1 && strpos($html, "id='glpisync-doc'") > strpos($html, '</form>'));
    $errors = $cfg::saveConfiguration($base + ['users_microsoft' => ['2'], 'users_google' => ['3'], 'users_invite' => ['3', '4']]);
    check('technicien coche dans deux listes : garde dans la premiere, signale', count($errors) === 1 && PluginGlpisyncCalendarUserState::getAll() === [2 => $MS, 3 => $GO, 4 => $IN], [$errors, PluginGlpisyncCalendarUserState::getAll()]);
    $CFG_GLPI['notifications_mailing'] = 0;
    resetStatics();
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    check('messagerie desactivee et technicien par invitation : alerte dans le bloc', str_contains($html, "<div class='alert alert-warning'>Invitation : l’envoi de mails est désactivé"));
    $CFG_GLPI['notifications_mailing'] = 1;
    PluginGlpisyncCalendarInviteClient::$sender = null;


    // ======================================================================
    //  Documentation : une fenêtre, des onglets, une recherche
    // ======================================================================
    echo "47. Documentation : une fenetre, sept onglets, une recherche\n";
    $reset();
    $CFG_GLPI['notifications_mailing'] = 1;
    Plugin::$active['oauthsso'] = true;
    PluginGlpisyncCalendarUserState::setAll([2 => $MS, 3 => $IN, 4 => $GO]);
    ob_start();
    $cfg::renderConfigForm();
    $html = ob_get_clean();
    $preview = $html;
    $all_tabs = ['start', 'settings', 'own', 'oauthsso', 'scope', 'google', 'invite'];
    $q = fn (string $text) => htmlspecialchars($text, ENT_QUOTES);
    $numbers = fn (string $h) => array_map(fn ($t) => (int) $t, $titles($h));

    check('une seule fenetre, large, qui defile', substr_count($html, "class='modal fade'") === 1 && str_contains($html, "<div class='modal fade' id='glpisync-doc'") && str_contains($html, "class='modal-dialog modal-xl modal-dialog-scrollable'"));
    preg_match_all("~data-glpisync-doc-tab='([a-z]+)'~", $html, $m);
    check('sept onglets, dans l ordre', $m[1] === $all_tabs, $m[1]);
    preg_match_all("~<div class='tab-pane fade( show active)?' id='glpisync-doc-pane-([a-z]+)' role='tabpanel' data-glpisync-doc-pane='([a-z]+)'>~", $html, $m);
    check('sept volets, seul le premier affiche au depart', $m[2] === $all_tabs && $m[3] === $all_tabs && array_filter($m[1]) === [0 => ' show active'], $m[1]);
    check('un seul onglet actif au depart', substr_count($html, "<button class='nav-link active'") === 1 && substr_count($html, "<button class='nav-link'") === 6);
    $head = strpos($html, "<div class='modal-header'>");
    $tools = substr($html, $head, strpos($html, "<div class='modal-body") - $head);
    check('recherche et onglets au-dessus de la zone qui defile', str_contains($tools, 'data-glpisync-doc-search') && str_contains($tools, 'data-glpisync-doc-clear') && str_contains($tools, 'data-glpisync-doc-status') && str_contains($tools, "<ul class='nav nav-tabs"));
    check('bouton « Documentation » en haut de la page, avant le formulaire', strpos($html, "data-glpisync-doc-open='start'") !== false && strpos($html, "data-glpisync-doc-open='start'") < strpos($html, '<form') && str_contains($html, "<i class='ti ti-book me-1'></i>Documentation</button>"));
    check('chaque bouton « Comment configurer ? » ouvre son onglet', str_contains($html, "data-bs-target='#glpisync-doc' data-glpisync-doc-open='microsoft'") && str_contains($html, "data-bs-target='#glpisync-doc' data-glpisync-doc-open='google'") && str_contains($html, "data-bs-target='#glpisync-doc' data-glpisync-doc-open='invite'"));
    $sections = substr_count($html, '<section data-glpisync-doc-section');
    check('chaque paragraphe est une unite de recherche', $sections === substr_count($html, "<h4 class='mt-4 mb-2'>") && $sections === substr_count($html, '</section>') && $sections === 4 + 3 + 8 + 8 + 9 + 9 + 6, $sections);
    check('un message « rien dans cet onglet » par volet, masque au depart', substr_count($html, "<div class='alert alert-info mt-3 mb-0 d-none' data-glpisync-doc-empty>") === 7);
    preg_match("~data-glpisync-doc-texts='([^']*)'~", $html, $m);
    $texts = json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES), true);
    check('textes du script lisibles', is_array($texts) && isset($texts['none'], $texts['found'], $texts['copy'], $texts['copied']) && str_contains($texts['found'], '%1') && str_contains($texts['found'], '%2'), $m[1] ?? null);
    preg_match_all("~data-glpisync-doc-goto='([a-z]+)'~", $html, $m);
    check('liens entre onglets : cibles existantes', count($m[1]) === 6 && array_diff($m[1], $all_tabs) === [], $m[1]);
    preg_match_all("~data-bs-target='#([^']+)'~", $html, $m);
    preg_match_all("~ id='([^']+)'~", $html, $ids);
    check('onglets et erreurs repliables : chaque cible existe', array_diff(array_unique($m[1]), $ids[1]) === [], array_values(array_diff(array_unique($m[1]), $ids[1])));
    check('identifiants uniques dans la page', count($ids[1]) === count(array_unique($ids[1])));
    check('script de la page : « Voir la solution » ouvre la documentation', str_contains($html, "link.setAttribute('data-bs-target', '#glpisync-doc');") && str_contains($html, "link.setAttribute('data-glpisync-doc-open', help.provider);") && !str_contains($html, "'glpisync-help-' + help.provider") && !str_contains($html, 'glpisync-help-tab'));
    check('script de la documentation : present une fois', substr_count($html, 'function fold(text)') === 1 && str_contains($html, 'data-glpisync-doc-ready') && str_contains($html, "open === 'microsoft'"));

    echo "48. Documentation : limiter Outlook a un groupe\n";
    $sc = $paneOf($html, 'scope');
    check('9 paragraphes numerotes', $numbers($sc) === [1, 2, 3, 4, 5, 6, 7, 8, 9], $titles($sc));
    check('les deux facons comparees, a ne pas cumuler', str_contains($sc, 'RBAC for Applications') && str_contains($sc, 'Application Access Policy') && str_contains($sc, '<strong>À retirer</strong>') && str_contains($sc, '<strong>À garder</strong>') && str_contains($sc, 'N’utilisez qu’une des deux façons'));
    check('groupe : extension de messagerie, membres directs', str_contains($sc, 'Sécurité à extension de messagerie') && str_contains($sc, '<strong>membres directs</strong>') && str_contains($sc, 'Un groupe de sécurité simple créé dans Entra'));
    check('role Exchange : declaration de l application, ID client de GLPI prerempli', str_contains($sc, $q('New-ServicePrincipal -AppId "cid-own" -ObjectId "<ID d’objet>" -DisplayName "GLPI Calendrier"')));
    check('role Exchange : perimetre sur les membres du groupe', str_contains($sc, $q('$dn = (Get-Group -Identity "GLPI-Agenda").DistinguishedName') . "\n" . $q('New-ManagementScope -Name "GLPI Agenda" -RecipientRestrictionFilter "MemberOfGroup -eq \'$dn\'"')));
    check('role Exchange : attribution et test', str_contains($sc, $q('New-ManagementRoleAssignment -App "<ID d’objet>" -Role "Application Calendars.ReadWrite" -CustomResourceScope "GLPI Agenda"')) && str_contains($sc, $q('Test-ServicePrincipalAuthorization -Identity "<ID d’objet>" -Resource "technicien@votredomaine.fr" | Format-Table')));
    check('role Exchange : la permission Entra se retire en dernier', strpos($sc, 'En dernier, retirer la permission dans Entra.') > strpos($sc, 'Test-ServicePrincipalAuthorization') && str_contains($sc, 'Révoquer le consentement d’administrateur'));
    check('regle d acces : commande et test', str_contains($sc, $q('New-ApplicationAccessPolicy -AppId "cid-own" -PolicyScopeGroupId "glpi-agenda@votredomaine.fr" -AccessRight RestrictAccess -Description "GLPI : agendas des techniciens"')) && str_contains($sc, $q('Test-ApplicationAccessPolicy -Identity "technicien@votredomaine.fr" -AppId "cid-own"')));
    check('delai et effet dans GLPI', str_contains($sc, '<strong>30 minutes à 2 heures</strong>') && str_contains($sc, 'repartent seules une fois qu’il est dans le groupe'));
    check('une commande = un bouton « Copier »', substr_count($sc, '<pre ') === 9 && substr_count($sc, 'data-glpisync-doc-copy title') === 9 && substr_count($html, 'data-glpisync-doc-copy title') === 9, [substr_count($sc, '<pre '), substr_count($html, 'data-glpisync-doc-copy title')]);
    foreach (['wait', 'open', 'testconn', 'objectid', 'group', 'rights'] as $item) {
        check("problemes courants : $item", str_contains($sc, "data-glpisync-help-item='$item'") && str_contains($sc, "id='glpisync-help-scope-errors-$item'"));
    }
    check('erreur 403 des onglets Outlook : renvoie vers la limite par groupe', substr_count($paneOf($html, 'own'), "data-glpisync-doc-goto='scope'") === 2 && substr_count($paneOf($html, 'oauthsso'), "data-glpisync-doc-goto='scope'") === 2);

    $cfg::saveConfiguration(['ms_source' => 'oauthsso:1', 'users_microsoft' => ['2']] + $base);
    ob_start();
    $cfg::renderConfigForm();
    $sc = $paneOf(ob_get_clean(), 'scope');
    check('application d OAuthSSO choisie : son ID client est prerempli', $cfg::getConnectionSettings()['client_id'] === 'cid-sso' && str_contains($sc, $q('-AppId "cid-sso"')) && !str_contains($sc, 'cid-own'), $cfg::getConnectionSettings()['client_id']);

    Config::$store['plugin:glpisynccalendar'] = [];
    Plugin::$active['oauthsso'] = false;
    resetStatics();
    ob_start();
    $cfg::renderConfigForm();
    $sc = $paneOf(ob_get_clean(), 'scope');
    check('aucune application renseignee : emplacement a remplir', str_contains($sc, $q('-AppId "<ID d’application>"')) && !str_contains($sc, '-AppId &quot;&quot;'), substr($sc, (int) strpos($sc, 'New-ServicePrincipal'), 120));
    Plugin::$active['oauthsso'] = true;

    echo "49. Documentation : demarrage, Google, invitation\n";
    $st = $paneOf($html, 'start');
    check('demarrage : 4 paragraphes, trois methodes, sept etapes', $numbers($st) === [1, 2, 3, 4] && substr_count($st, '<tr><td>') === 3 && substr_count($st, "<li class='mb-2'>") === 7 && str_contains($st, "data-glpisync-doc-goto='scope'"), $titles($st));
    $go = $paneOf($html, 'google');
    check('Google : pas de limite par groupe, dit clairement', $numbers($go) === [1, 2, 3, 4, 5, 6, 7, 8, 9] && str_contains($go, 'Limiter l’accès : ce que Google permet') && str_contains($go, '<strong>tous les comptes</strong>') && str_contains($go, "data-glpisync-doc-goto='invite'"));
    check('invitation : 6 paragraphes, inchanges', $numbers($paneOf($html, 'invite')) === [1, 2, 3, 4, 5, 6]);
    check('ancien appel (deux arguments) toujours accepte', (function () {
        ob_start();
        PluginGlpisyncCalendarHelp::renderModals([], '');
        $out = ob_get_clean();
        return str_contains($out, "id='glpisync-doc'") && str_contains($out, '&lt;ID d’application&gt;');
    })());

    echo "50. Page allegee : les explications sont dans la documentation\n";
    $page = substr($html, 0, (int) strpos($html, "<div class='modal fade'"));
    check('plus de liste ni de phrase d aide dans la page', !str_contains($page, '<li>') && !str_contains($page, 'form-hint') && !str_contains($page, 'card-subtitle') && !str_contains($page, 'text-secondary ms-2') && !str_contains($page, 'Rien ne revient') && !str_contains($page, 'Il ne lit ni'));
    check('titres de parties sans sous-titre', str_contains($page, "<h2 class='mt-4 mb-3'>1. Ce qui est synchronisé</h2>") && str_contains($page, "<h2 class='mt-4 mb-3'>2. Comment GLPI atteint l’agenda des techniciens</h2>") && str_contains($page, "<h2 class='mt-4 mb-3'>3. Suivi</h2>"));
    check('chaque bloc a son bouton d aide : trois methodes, deux reglages', substr_count($page, "<i class='ti ti-help me-1'></i>Comment configurer ?") === 3 && substr_count($page, "<i class='ti ti-help me-1'></i>Comment ça marche ?") === 2);
    check('les boutons des reglages ouvrent le bon paragraphe', str_contains($page, "data-glpisync-doc-open='settings' data-glpisync-help-open='direction'") && str_contains($page, "data-glpisync-doc-open='settings' data-glpisync-help-open='private'"));
    check('le rappel « valeurs enregistrees » est une infobulle du bouton de test', substr_count($page, "title='Teste les valeurs enregistrées'") === 3);
    check('ce qui reste utile est garde : expediteur, compte de service', str_contains($page, 'Expéditeur des invitations : <strong>noreply@glpi.test</strong></p>') && str_contains($page, 'ID client à autoriser : <code>1234567890</code>'));
    $se = $paneOf($html, 'settings');
    check('onglet Reglages : 3 paragraphes, reperes pour les boutons', $numbers($se) === [1, 2, 3] && str_contains($se, "<section data-glpisync-doc-section data-glpisync-help-item='direction'>") && str_contains($se, "<section data-glpisync-doc-section data-glpisync-help-item='private'>"), $titles($se));
    check('onglet Reglages : les trois sens et les trois choix pour le prive', str_contains($se, '<strong>GLPI → agenda</strong>') && str_contains($se, '<strong>Agenda → GLPI</strong>') && str_contains($se, '<strong>Les deux sens</strong>') && str_contains($se, '<strong>Occupé</strong>') && str_contains($se, '« Privé »') && str_contains($se, '<strong>Ne pas importer</strong>') && str_contains($se, '<strong>Tout importer</strong>'));
    check('onglet Reglages : ce qui n est jamais retire', str_contains($se, 'rien n’est retiré pour cause de chevauchement') && str_contains($se, 'n’efface rien dans son agenda'));
    check('onglet Demarrage : methodes utilisables ensemble', str_contains($st, 'Une méthode sans technicien n’a pas besoin d’être renseignée.'));

    echo "51. Listes de techniciens : recherche par adresse mail\n";
    $DB->t['glpi_useremails'] = [['users_id' => 2, 'email' => 'bob.pro@acme.test', 'is_default' => 1], ['users_id' => 2, 'email' => 'bob.perso@autre.test', 'is_default' => 0]];
    resetStatics();
    ob_start();
    $cfg::renderConfigForm();
    ob_get_clean();
    $labels = Dropdown::$seen['users_invite'][0];
    check('l adresse par defaut suit le nom', str_ends_with((string) ($labels[2] ?? ''), ' — bob.pro@acme.test') && !str_contains((string) ($labels[2] ?? ''), 'bob.perso'), $labels[2] ?? null);
    check('meme liste pour les trois methodes', Dropdown::$seen['users_microsoft'][0] === $labels && Dropdown::$seen['users_google'][0] === $labels);
    check('sans adresse : le nom seul', count(array_filter($labels, fn ($l) => !str_contains((string) $l, '@'))) >= 1, $labels);
    $DB->t['glpi_useremails'] = [];

    echo "52. Onglet du plugin : icone\n";
    $tab = (new PluginGlpisyncCalendarConfig())->getTabNameForItem(new Config());
    check('nom de l onglet precede d une icone', str_contains($tab, '<i class="ti ti-calendar-repeat me-2"></i>GLPI Sync Calendar'), $tab);

    echo "53. Refus d'acces : exception de GLPI, plus de fonction supprimee\n";
    Session::$admin = false;
    $refused = null;
    try {
        ob_start();
        PluginGlpisyncCalendarConfig::renderConfigForm();
    } catch (\Glpi\Exception\Http\AccessDeniedHttpException $e) {
        $refused = $e;
    } finally {
        $shown = ob_get_clean();
    }
    check('page de reglages sans le droit : refus par exception, rien d affiche', $refused !== null && $shown === '', $shown);
    check('onglet masque sans le droit', (new PluginGlpisyncCalendarConfig())->getTabNameForItem(new Config()) === '');
    check('contenu de l onglet refuse sans le droit', PluginGlpisyncCalendarConfig::displayTabContentForItem(new Config()) === false);
    Session::$admin = true;

    $sources = [];
    $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS));
    foreach ($walker as $entry) {
        $path = str_replace('\\', '/', $entry->getPathname());
        if (str_ends_with($path, '.php') && !str_contains($path, '/tests/') && !str_contains($path, '/.git/')) {
            $sources[substr($path, strlen(str_replace('\\', '/', $plugin)) + 1)] = file_get_contents($path);
        }
    }
    $all = implode("\n", $sources);
    check('Html::displayRightError (supprimee par GLPI 12) n est plus appelee', !str_contains($all, 'displayRightError'));

    echo "54. Fichiers d'entree selon la serie de GLPI\n";
    $setup = $sources['setup.php'];
    $constant = static function (string $name) use ($setup): string {
        return preg_match("/define\\('" . $name . "', '([^']*)'\\)/", $setup, $m) ? $m[1] : '';
    };
    $series = str_starts_with($constant('PLUGIN_GLPISYNCCALENDAR_MIN_GLPI'), '12.') ? 12 : 11;
    echo "   serie detectee : GLPI $series\n";

    Session::$csrf_calls = 0;
    ob_start();
    PluginGlpisyncCalendarConfig::renderConfigForm();
    $page = ob_get_clean();

    check('auteur et page d accueil du plugin', str_contains($setup, "'author'       => 'REINERT Joris'") && str_contains($setup, '/GLPI_PLUGIN_JORIS/glpisynccalendar/src/branch/GLPI_11/docs/index.md'));
    check('le formulaire et les boutons sont toujours la', str_contains($page, "name='update'") && str_contains($page, 'data-glpisync-action'));

    if ($series === 11) {
        check('GLPI 11 : version 1.0.0_beta1, bornes 11.0.0 a 11.9.99', $constant('PLUGIN_GLPISYNCCALENDAR_VERSION') === '1.0.0_beta1' && $constant('PLUGIN_GLPISYNCCALENDAR_MIN_GLPI') === '11.0.0' && $constant('PLUGIN_GLPISYNCCALENDAR_MAX_GLPI') === '11.9.99');
        check('GLPI 11 : plugin declare compatible CSRF', str_contains($setup, "\$PLUGIN_HOOKS['csrf_compliant']"));
        check('GLPI 11 : jeton CSRF dans le formulaire et dans les appels', str_contains($page, "name='_glpi_csrf_token'") && str_contains($page, "'X-Glpi-Csrf-Token': current.csrf") && Session::$csrf_calls === 2, Session::$csrf_calls);
        check('GLPI 11 : inclusion de GLPI dans les deux pages', str_contains($sources['front/config.form.php'], "inc/includes.php") && str_contains($sources['ajax/action.php'], "inc/includes.php"));
    } else {
        check('GLPI 12 : version 1.1.0_beta1, bornes 12.0.0 a 12.0.99', $constant('PLUGIN_GLPISYNCCALENDAR_VERSION') === '1.1.0_beta1' && $constant('PLUGIN_GLPISYNCCALENDAR_MIN_GLPI') === '12.0.0' && $constant('PLUGIN_GLPISYNCCALENDAR_MAX_GLPI') === '12.0.99');
        check('GLPI 12 : PHP 8.3 au minimum', str_contains($setup, "'min' => '8.3.0'"));
        check('GLPI 12 : plus de crochet csrf_compliant', !str_contains($all, 'csrf_compliant'));
        check('GLPI 12 : plus de jeton CSRF, ni dans le formulaire ni dans les appels', !str_contains($page, '_glpi_csrf_token') && !str_contains($page, 'X-Glpi-Csrf-Token') && !str_contains($page, 'csrf') && Session::$csrf_calls === 0, Session::$csrf_calls);
        check('GLPI 12 : Session::getNewCSRFToken (depreciee) n est plus appelee', !str_contains($all, 'getNewCSRFToken'));
        check('GLPI 12 : plus d inclusion de inc/includes.php', !str_contains($all, 'inc/includes.php'));
        check('GLPI 12 : les appels restent en POST, sur la meme origine', str_contains($page, "method: 'POST'") && str_contains($page, "credentials: 'same-origin'") && str_contains($page, "<form method='post'"));
    }

    echo "55. Documentation et fichiers du depot\n";
    $docs = $plugin . '/docs';
    $pages = [];
    if (is_dir($docs)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($docs, FilesystemIterator::SKIP_DOTS)) as $entry) {
            $path = str_replace('\\', '/', $entry->getPathname());
            if (str_ends_with($path, '.md')) {
                $pages[$path] = file_get_contents($path);
            }
        }
    }
    check('documentation : accueil et trois guides', isset($pages[str_replace('\\', '/', $docs) . '/index.md']) && is_file("$docs/utilisateur/index.md") && is_file("$docs/administrateur/index.md") && is_file("$docs/developpeur/index.md") && is_file("$docs/_config.yml"), array_keys($pages));

    $pages[str_replace('\\', '/', $plugin) . '/README.md'] = (string) file_get_contents($plugin . '/README.md');
    $broken = [];
    $untitled = [];
    foreach ($pages as $path => $text) {
        if (!str_ends_with($path, 'README.md') && preg_match('/^---\ntitle: .+\n/', str_replace("\r\n", "\n", $text)) !== 1) {
            $untitled[] = $path;
        }
        // Liens et images vers des fichiers du dépôt (hors blocs de code).
        $prose = preg_replace('/```.*?```/s', '', $text);
        preg_match_all('/\]\(([^)\s]+)\)/', (string) $prose, $links);
        foreach ($links[1] as $link) {
            if (preg_match('#^(https?:|mailto:|\#)#', $link)) {
                continue;
            }
            $target = dirname($path) . '/' . explode('#', $link)[0];
            if (!is_file($target)) {
                $broken[] = basename($path) . ' -> ' . $link;
            }
        }
    }
    check('chaque page de la documentation a un titre', $untitled === [], $untitled);
    check('aucun lien ni image interne casse (documentation et README)', $broken === [], $broken);

    $readme = $pages[str_replace('\\', '/', $plugin) . '/README.md'];
    check('README : plus de mention « plus maintenu », plus d adresse GitHub', stripos($readme, 'PLUS MAINTENU') === false && stripos($readme, 'github.com') === false);
    check('README : les deux series de GLPI et leurs versions', str_contains($readme, '`GLPI_11`') && str_contains($readme, '`GLPI_12`') && str_contains($readme, '1.0.0_beta1') && str_contains($readme, '1.1.0_beta1'));
    $changelog = (string) @file_get_contents($plugin . '/CHANGELOG.md');
    check('journal des changements : section de la version installee', str_contains($changelog, '## ' . $constant('PLUGIN_GLPISYNCCALENDAR_VERSION') . ' '), $constant('PLUGIN_GLPISYNCCALENDAR_VERSION'));
    check('licence presente', is_file($plugin . '/LICENSE') && str_contains((string) file_get_contents($plugin . '/LICENSE'), 'GNU GENERAL PUBLIC LICENSE'));

    if (getenv('GLPISYNC_PREVIEW')) {
        file_put_contents(getenv('GLPISYNC_PREVIEW'), $preview);
        echo "apercu ecrit\n";
    }

    echo "\n$ok reussis, $ko echecs\n";
    exit($ko > 0 ? 1 : 0);
}
