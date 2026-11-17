<?php

/**
 * Google Agenda (Google Workspace), avec un COMPTE DE SERVICE et la délégation
 * au niveau du domaine.
 *
 * Le compte de service signe une demande au nom de chaque technicien (champ
 * `sub`) ; Google délivre alors un jeton valable pour son agenda. Aucun
 * technicien n'a de compte à relier. Ce que le compte de service a le droit de
 * faire se règle dans la console d'administration Google (Sécurité > Contrôle
 * des accès et des données > Commandes des API > Gérer la délégation au niveau
 * du domaine), avec la portée SCOPE.
 *
 * Réservé à Google Workspace : un compte Gmail personnel ne peut pas être
 * délégué de cette façon.
 */
class PluginGlpisyncCalendarGoogleClient implements PluginGlpisyncCalendarCalendarClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const EVENTS    = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    /** Pages de 250 rendez-vous lues au plus pour une période. */
    private const MAX_PAGES = 10;

    /** Marqueurs d'agenda qui ne sont pas des rendez-vous. */
    private const SKIPPED_TYPES = ['workingLocation', 'birthday'];

    /** @var array{client_email:string,private_key:string,client_id:string} */
    private array $key;

    /** @var array<string,array{token:string,expires:int}> jeton par technicien */
    private array $tokens = [];

    /** Refus qui vaut pour tout le monde : un seul essai par exécution. */
    private ?PluginGlpisyncCalendarApiException $global_failure = null;

    /**
     * @param array<string,mixed> $key contenu du fichier JSON du compte de service
     */
    public function __construct(array $key)
    {
        $this->key = [
            'client_email' => trim((string) ($key['client_email'] ?? '')),
            'private_key'  => (string) ($key['private_key'] ?? ''),
            'client_id'    => trim((string) ($key['client_id'] ?? '')),
        ];
    }

    public function getLabel(): string
    {
        return 'Google Agenda';
    }

    public function createEvent(string $mailbox, array $event): string
    {
        $response = $this->call('POST', self::EVENTS, $mailbox, $this->payload($event), false);
        $event_id = (string) ($response['json']['id'] ?? '');
        if ($event_id === '') {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::REJECTED,
                'Réponse Google inattendue : identifiant du rendez-vous absent.'
            );
        }

        return $event_id;
    }

    public function updateEvent(string $mailbox, string $event_id, array $event): string
    {
        /*
         * `status: confirmed` : un rendez-vous supprimé reste un temps
         * modifiable chez Google, à l'état « annulé » — donc invisible. Le
         * confirmer le fait réapparaître, ce qui est bien ce qu'on veut ici.
         */
        $this->call(
            'PATCH',
            self::EVENTS . '/' . rawurlencode($event_id),
            $mailbox,
            $this->payload($event) + ['status' => 'confirmed'],
            true
        );

        return $event_id;
    }

    public function deleteEvent(string $mailbox, string $event_id): void
    {
        $this->call('DELETE', self::EVENTS . '/' . rawurlencode($event_id), $mailbox, null, true);
    }

    public function listEvents(string $mailbox, string $from, string $to): array
    {
        $query = [
            'timeMin'      => $from . 'Z',
            'timeMax'      => $to . 'Z',
            // Chaque occurrence d'une série devient un rendez-vous à part entière.
            'singleEvents' => 'true',
            'orderBy'      => 'startTime',
            'maxResults'   => '250',
        ];

        $events = [];
        $page_token = '';
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = $this->call(
                'GET',
                self::EVENTS . '?' . http_build_query(
                    $query + ($page_token !== '' ? ['pageToken' => $page_token] : []),
                    '',
                    '&',
                    PHP_QUERY_RFC3986
                ),
                $mailbox,
                null,
                false
            );

            foreach ((array) ($response['json']['items'] ?? []) as $item) {
                $event = is_array($item) ? $this->normalize($item) : null;
                if ($event !== null) {
                    $events[] = $event;
                }
            }

            $page_token = (string) ($response['json']['nextPageToken'] ?? '');
            if ($page_token === '') {
                break;
            }
        }

        return $events;
    }

    public function updateEventFields(string $mailbox, string $event_id, array $event): void
    {
        // `date` (journée entière) et `dateTime` s'excluent : celui qui ne sert pas est effacé.
        $moment = static fn (string $value): array => !empty($event['all_day'])
            ? ['date' => $value, 'dateTime' => null]
            : ['dateTime' => $value . 'Z', 'date' => null];

        $this->call('PATCH', self::EVENTS . '/' . rawurlencode($event_id), $mailbox, [
            'summary' => $event['subject'],
            'start'   => $moment($event['start']),
            'end'     => $moment($event['end']),
        ], true);
    }

    public function testConnection(): string
    {
        // Sans `sub` : le jeton est celui du compte de service lui-même. Cela
        // prouve que la clé est bonne, pas encore que la délégation est faite.
        $this->getToken('', true);

        return 'Clé acceptée par Google pour le compte de service ' . $this->key['client_email']
            . '. Vérifiez ensuite la délégation avec « Tester l’accès » sur un technicien.';
    }

    public function testAccess(string $mailbox): string
    {
        $this->call('GET', self::EVENTS . '?maxResults=1', $mailbox, null, false);

        return 'Accès à l’agenda Google de ' . $mailbox . ' : OK.';
    }

    /**
     * @param array{subject:string,body_html:string,start:string,end:string} $event
     * @return array<string,mixed>
     */
    private function payload(array $event): array
    {
        return [
            'summary'     => $event['subject'],
            'description' => $event['body_html'],
            // « Z » = UTC : Google l'affiche dans le fuseau de chaque technicien.
            'start'       => ['dateTime' => $event['start'] . 'Z'],
            'end'         => ['dateTime' => $event['end'] . 'Z'],
        ];
    }

    /**
     * @param array<string,mixed> $item rendez-vous tel que Google le rend
     * @return array{id:string,subject:string,all_day:bool,start:string,end:string,preview:string,location:string}|null
     */
    private function normalize(array $item): ?array
    {
        $id = (string) ($item['id'] ?? '');
        if (
            $id === ''
            || (string) ($item['status'] ?? '') === 'cancelled'
            || in_array((string) ($item['eventType'] ?? ''), self::SKIPPED_TYPES, true)
        ) {
            return null;
        }

        // Invitation refusée par le technicien : ce n'est pas un rendez-vous pour lui.
        foreach ((array) ($item['attendees'] ?? []) as $attendee) {
            if (!empty($attendee['self']) && (string) ($attendee['responseStatus'] ?? '') === 'declined') {
                return null;
            }
        }

        $day = isset($item['start']['date']);
        if ($day) {
            $start = (string) $item['start']['date'];
            $end = (string) ($item['end']['date'] ?? '');
        } else {
            if (empty($item['start']['dateTime']) || empty($item['end']['dateTime'])) {
                return null;
            }
            try {
                // Google rend l'heure avec son décalage (« 2026-11-20T09:00:00+01:00 ») : ramenée en UTC.
                $utc = new DateTimeZone('UTC');
                $start = (new DateTimeImmutable((string) $item['start']['dateTime']))
                    ->setTimezone($utc)->format('Y-m-d\TH:i:s');
                $end = (new DateTimeImmutable((string) $item['end']['dateTime']))
                    ->setTimezone($utc)->format('Y-m-d\TH:i:s');
            } catch (Throwable $e) {
                return null;
            }
        }
        if ($start === '' || $end === '') {
            return null;
        }

        $preview = trim(html_entity_decode(strip_tags((string) ($item['description'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return [
            'id'       => $id,
            'subject'  => PluginGlpisyncCalendarEventData::subject((string) ($item['summary'] ?? '')),
            'all_day'  => $day,
            'start'    => $start,
            'end'      => $end,
            'preview'  => mb_substr($preview, 0, 255),
            'location' => trim((string) ($item['location'] ?? '')),
            // Google Agenda : visibilité « privé » ou « confidentiel ».
            'private'  => in_array((string) ($item['visibility'] ?? ''), ['private', 'confidential'], true),
        ];
    }

    /**
     * @param array<string,mixed>|null $payload
     * @param bool $on_event l'appel vise un rendez-vous existant : 404 ou 410
     *                       veulent alors dire qu'il n'existe plus
     * @return array{status:int,body:string,json:array<string,mixed>}
     */
    private function call(string $method, string $url, string $mailbox, ?array $payload, bool $on_event): array
    {
        $response = PluginGlpisyncCalendarHttp::json($method, $url, $this->getToken($mailbox), $payload);

        $status = $response['status'];
        if ($status >= 200 && $status < 300) {
            return $response;
        }

        $detail = trim((string) ($response['json']['error']['message'] ?? $response['body']));
        $reason = (string) ($response['json']['error']['errors'][0]['reason'] ?? '');
        $message = sprintf('Google Agenda [%d] %s', $status, $detail);

        $rate_limited = $status === 403
            && in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded'], true);
        if ($rate_limited || PluginGlpisyncCalendarHttp::isTransient($status)) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::UNREACHABLE,
                'Google indisponible : ' . $message,
                $status
            );
        }
        if ($status === 401 || $status === 403) {
            unset($this->tokens[$mailbox]);
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::DENIED,
                sprintf('Google refuse l’accès à l’agenda de %s : %s', $mailbox, $detail),
                $status
            );
        }
        if ($on_event && ($status === 404 || $status === 410)) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::EVENT_GONE,
                $message,
                $status
            );
        }

        throw new PluginGlpisyncCalendarApiException(PluginGlpisyncCalendarApiException::REJECTED, $message, $status);
    }

    /**
     * Jeton valable pour l'agenda d'un technicien.
     *
     * Les libellés d'erreur sont ceux du tableau « JWT error codes » de la
     * documentation Google des comptes de service.
     *
     * @param string $mailbox '' : jeton du compte de service lui-même (test)
     */
    private function getToken(string $mailbox, bool $force = false): string
    {
        if (isset($this->tokens[$mailbox]) && $this->tokens[$mailbox]['expires'] > time() + 120) {
            return $this->tokens[$mailbox]['token'];
        }
        if (!$force && $this->global_failure !== null) {
            throw $this->global_failure;
        }

        try {
            $response = PluginGlpisyncCalendarHttp::postForm(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $this->buildAssertion($mailbox),
            ]);
        } catch (PluginGlpisyncCalendarApiException $e) {
            $this->global_failure = $e;
            throw $e;
        }

        $status = $response['status'];
        if ($status >= 200 && $status < 300 && !empty($response['json']['access_token'])) {
            $this->global_failure = null;
            $this->tokens[$mailbox] = [
                'token'   => (string) $response['json']['access_token'],
                'expires' => time() + max(60, (int) ($response['json']['expires_in'] ?? 0)),
            ];
            return $this->tokens[$mailbox]['token'];
        }

        $error = (string) ($response['json']['error'] ?? '');
        $description = trim((string) ($response['json']['error_description'] ?? ''));

        if (PluginGlpisyncCalendarHttp::isTransient($status)) {
            throw $this->global_failure = new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::UNREACHABLE,
                sprintf('Google indisponible [%d].', $status),
                $status
            );
        }

        // Adresse inconnue du domaine : ne concerne que ce technicien.
        if (
            $error === 'invalid_grant'
            && (stripos($description, 'Invalid email') !== false || stripos($description, 'Not a valid email') !== false)
        ) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND,
                sprintf(
                    'Aucun compte Google Workspace pour %s : l’adresse de la fiche GLPI doit être celle de son compte.',
                    $mailbox
                ),
                $status
            );
        }

        // Délégation absente, incomplète ou bloquée : vaut pour tous les techniciens.
        if (in_array($error, ['unauthorized_client', 'access_denied', 'admin_policy_enforced'], true)) {
            throw $this->global_failure = new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::DENIED,
                sprintf(
                    'Google refuse la délégation : dans la console d’administration Google (Sécurité > Contrôle des '
                    . 'accès et des données > Commandes des API > Gérer la délégation au niveau du domaine), autorisez '
                    . 'l’ID client %s — le numéro, pas l’adresse du compte de service — avec la portée %s. '
                    . 'La prise d’effet peut demander jusqu’à 24 heures.',
                    $this->key['client_id'] !== '' ? $this->key['client_id'] : 'du compte de service',
                    self::SCOPE
                ),
                $status
            );
        }

        $hint = stripos($description, 'short-lived') !== false
            ? ' Vérifiez l’heure du serveur GLPI.'
            : '';

        throw $this->global_failure = new PluginGlpisyncCalendarApiException(
            PluginGlpisyncCalendarApiException::CONFIG,
            sprintf(
                'Google refuse la clé du compte de service [%d] : %s.%s',
                $status,
                $description !== '' ? $description : ($error !== '' ? $error : 'réponse inattendue'),
                $hint
            ),
            $status
        );
    }

    /**
     * Demande de jeton signée par le compte de service (JWT, RS256).
     */
    private function buildAssertion(string $mailbox): string
    {
        if ($this->key['client_email'] === '' || $this->key['private_key'] === '') {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::CONFIG,
                'Clé du compte de service Google incomplète : collez le fichier JSON entier.'
            );
        }

        /*
         * Google refuse une demande datée du futur, ou valable plus d'une heure.
         * Une minute de recul et 50 minutes de validité laissent de la marge à
         * une horloge de serveur légèrement décalée.
         */
        $now = time();
        $claims = [
            'iss'   => $this->key['client_email'],
            'scope' => self::SCOPE,
            'aud'   => self::TOKEN_URL,
            'iat'   => $now - 60,
            'exp'   => $now + 3000,
        ];
        if ($mailbox !== '') {
            $claims['sub'] = $mailbox;
        }

        $unsigned = $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            . '.' . $this->base64Url((string) json_encode($claims, JSON_UNESCAPED_SLASHES));

        $signature = '';
        $private_key = openssl_pkey_get_private($this->key['private_key']);
        if ($private_key === false || !openssl_sign($unsigned, $signature, $private_key, OPENSSL_ALGO_SHA256)) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::CONFIG,
                'Clé privée du compte de service Google illisible : collez le fichier JSON tel que Google l’a fourni.'
            );
        }

        return $unsigned . '.' . $this->base64Url($signature);
    }

    private function base64Url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
