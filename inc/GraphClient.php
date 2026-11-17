<?php

/**
 * Outlook (Microsoft 365) par Microsoft Graph, avec un jeton d'APPLICATION
 * (flux « client credentials »).
 *
 * GLPI s'identifie en son nom propre, avec une application Entra : celle
 * d'OAuthSSO ou une application dédiée, au choix dans la configuration. Aucun
 * technicien n'a de compte à relier ; ce que l'application a le droit de faire
 * se règle dans Entra (permission d'application Calendars.ReadWrite).
 *
 * Il n'existe pas de « /me » avec un tel jeton : chaque appel désigne la boîte
 * visée. Microsoft ne garantit que l'identifiant de connexion (UPN) dans
 * l'adresse ; une simple adresse mail peut être refusée (404), d'où les essais
 * successifs de PluginGlpisyncCalendarUserState::tryMailboxes.
 *
 * Les identifiants par défaut de Graph sont utilisés, PAS les identifiants
 * immuables : un rendez-vous supprimé dans Outlook perd alors son identifiant
 * (404), ce qui permet de le savoir disparu.
 */
class PluginGlpisyncCalendarGraphClient implements PluginGlpisyncCalendarCalendarClient
{
    public const ROLE = 'Calendars.ReadWrite';

    private const BASE  = 'https://graph.microsoft.com/v1.0';
    private const SCOPE = 'https://graph.microsoft.com/.default';

    /** Pages de 100 rendez-vous lues au plus pour une période. */
    private const MAX_PAGES = 20;

    /** @var array{tenant_id:string,client_id:string,client_secret:string} */
    private array $settings;

    /** @var array{token:string,expires:int}|null */
    private ?array $token = null;

    /** Refus du jeton : un seul essai par exécution, pas un par élément. */
    private ?PluginGlpisyncCalendarApiException $token_failure = null;

    /**
     * @param array{tenant_id:string,client_id:string,client_secret:string} $settings
     */
    public function __construct(array $settings)
    {
        $this->settings = $settings;
    }

    public function getLabel(): string
    {
        return 'Outlook';
    }

    public function createEvent(string $mailbox, array $event): string
    {
        $response = $this->call('POST', $this->url($mailbox, '/events'), $mailbox, $this->payload($event), false);
        $event_id = (string) ($response['json']['id'] ?? '');
        if ($event_id === '') {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::REJECTED,
                'Réponse Microsoft inattendue : identifiant du rendez-vous absent.'
            );
        }

        return $event_id;
    }

    public function updateEvent(string $mailbox, string $event_id, array $event): string
    {
        $this->call('PATCH', $this->eventUrl($mailbox, $event_id), $mailbox, $this->payload($event), true);

        return $event_id;
    }

    public function deleteEvent(string $mailbox, string $event_id): void
    {
        $this->call('DELETE', $this->eventUrl($mailbox, $event_id), $mailbox, null, true);
    }

    public function listEvents(string $mailbox, string $from, string $to): array
    {
        // Sans décalage dans la valeur, Graph lit ces bornes en UTC ; « Z » le dit.
        $url = $this->url($mailbox, '/calendarView')
            . '?startDateTime=' . $from . 'Z&endDateTime=' . $to . 'Z&$top=100'
            . '&$select=id,subject,bodyPreview,start,end,isAllDay,isCancelled,responseStatus,location,sensitivity';

        $events = [];
        for ($page = 0; $url !== '' && $page < self::MAX_PAGES; $page++) {
            $response = $this->call('GET', $url, $mailbox, null, false, ['Prefer: outlook.timezone="UTC"']);

            foreach ((array) ($response['json']['value'] ?? []) as $item) {
                $event = is_array($item) ? $this->normalize($item) : null;
                if ($event !== null) {
                    $events[] = $event;
                }
            }

            // La suite n'est suivie que chez Microsoft Graph : le jeton ne part nulle part ailleurs.
            $next = (string) ($response['json']['@odata.nextLink'] ?? '');
            $url = str_starts_with($next, 'https://graph.microsoft.com/') ? $next : '';
        }

        return $events;
    }

    public function updateEventFields(string $mailbox, string $event_id, array $event): void
    {
        $day = !empty($event['all_day']);
        $this->call('PATCH', $this->eventUrl($mailbox, $event_id), $mailbox, [
            'subject'  => $event['subject'],
            // Une journée entière va de minuit à minuit.
            'start'    => ['dateTime' => $event['start'] . ($day ? 'T00:00:00' : ''), 'timeZone' => 'UTC'],
            'end'      => ['dateTime' => $event['end'] . ($day ? 'T00:00:00' : ''), 'timeZone' => 'UTC'],
            'isAllDay' => $day,
        ], true);
    }

    public function testConnection(): string
    {
        $token = $this->getToken(true);
        if (in_array(self::ROLE, $this->getTokenRoles($token), true)) {
            return 'Connexion établie : l’application a bien la permission ' . self::ROLE . '.';
        }

        throw new PluginGlpisyncCalendarApiException(
            PluginGlpisyncCalendarApiException::DENIED,
            'Microsoft accepte l’application, mais elle n’a pas la permission d’application ' . self::ROLE
            . '. Ajoutez-la dans Entra (API autorisées > Microsoft Graph > Autorisations d’application) '
            . 'puis accordez le consentement administrateur. Si vous limitez l’accès par un rôle Exchange '
            . '(RBAC for Applications), ce message est normal : utilisez « Tester l’accès » sur un technicien.'
        );
    }

    public function testAccess(string $mailbox): string
    {
        $response = $this->call('GET', $this->url($mailbox, '/calendar') . '?$select=id,name', $mailbox, null, false);
        $name = (string) ($response['json']['name'] ?? '');

        return 'Accès au calendrier Outlook de ' . $mailbox . ' : OK'
            . ($name !== '' ? ' (« ' . $name . ' »).' : '.');
    }

    private function url(string $mailbox, string $path): string
    {
        return self::BASE . '/users/' . rawurlencode($mailbox) . $path;
    }

    private function eventUrl(string $mailbox, string $event_id): string
    {
        return $this->url($mailbox, '/events/' . rawurlencode($event_id));
    }

    /**
     * @param array{subject:string,body_html:string,start:string,end:string} $event
     * @return array<string,mixed>
     */
    private function payload(array $event): array
    {
        return [
            'subject'    => $event['subject'],
            'body'       => ['contentType' => 'HTML', 'content' => $event['body_html']],
            // En UTC : Outlook l'affiche dans le fuseau de chaque technicien.
            'start'      => ['dateTime' => $event['start'], 'timeZone' => 'UTC'],
            'end'        => ['dateTime' => $event['end'], 'timeZone' => 'UTC'],
            'isAllDay'   => false,
            'categories' => ['GLPI'],
        ];
    }

    /**
     * @param array<string,mixed> $item rendez-vous tel que Graph le rend
     * @return array{id:string,subject:string,all_day:bool,start:string,end:string,preview:string,location:string}|null
     */
    private function normalize(array $item): ?array
    {
        $id = (string) ($item['id'] ?? '');
        $start = (string) ($item['start']['dateTime'] ?? '');
        $end = (string) ($item['end']['dateTime'] ?? '');
        if ($id === '' || strlen($start) < 19 || strlen($end) < 19) {
            return null;
        }
        if (!empty($item['isCancelled']) || (string) ($item['responseStatus']['response'] ?? '') === 'declined') {
            return null;
        }

        $day = !empty($item['isAllDay']);

        return [
            'id'       => $id,
            'subject'  => PluginGlpisyncCalendarEventData::subject((string) ($item['subject'] ?? '')),
            'all_day'  => $day,
            // « 2026-11-20T08:00:00.0000000 » : on garde la date, et l'heure sauf pour une journée entière.
            'start'    => substr($start, 0, $day ? 10 : 19),
            'end'      => substr($end, 0, $day ? 10 : 19),
            'preview'  => trim((string) ($item['bodyPreview'] ?? '')),
            'location' => trim((string) ($item['location']['displayName'] ?? '')),
            // Outlook : « privé », « personnel » ou « confidentiel ».
            'private'  => !in_array((string) ($item['sensitivity'] ?? 'normal'), ['', 'normal'], true),
        ];
    }

    /**
     * @param array<string,mixed>|null $payload
     * @param bool $on_event l'appel vise un rendez-vous existant : un 404 veut
     *                       alors dire qu'il a été supprimé dans Outlook
     * @param string[] $headers
     * @return array{status:int,body:string,json:array<string,mixed>}
     */
    private function call(
        string $method,
        string $url,
        string $mailbox,
        ?array $payload,
        bool $on_event,
        array $headers = []
    ): array {
        $response = PluginGlpisyncCalendarHttp::json($method, $url, $this->getToken(), $payload, $headers);

        $status = $response['status'];
        if ($status >= 200 && $status < 300) {
            return $response;
        }

        $detail = trim((string) ($response['json']['error']['message'] ?? $response['body']));
        $message = sprintf('Microsoft Graph [%d] %s', $status, $detail);

        if (PluginGlpisyncCalendarHttp::isTransient($status)) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::UNREACHABLE,
                'Microsoft indisponible : ' . $message,
                $status
            );
        }
        if ($status === 401 || $status === 403) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::DENIED,
                sprintf(
                    'Microsoft refuse l’accès au calendrier de %s : vérifiez dans Entra la permission '
                    . 'd’application %s (consentement administrateur), son périmètre, et la licence de la boîte.%s',
                    $mailbox,
                    self::ROLE,
                    $detail !== '' ? ' Réponse de Microsoft : ' . $detail : ''
                ),
                $status
            );
        }
        if ($status === 404) {
            throw $on_event
                ? new PluginGlpisyncCalendarApiException(PluginGlpisyncCalendarApiException::EVENT_GONE, $message, 404)
                : new PluginGlpisyncCalendarApiException(
                    PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND,
                    sprintf(
                        'Aucune boîte Microsoft 365 pour %s : il faut l’identifiant de connexion Microsoft du '
                        . 'technicien (adresse mail ou identifiant de sa fiche GLPI).',
                        $mailbox
                    ),
                    404
                );
        }

        throw new PluginGlpisyncCalendarApiException(PluginGlpisyncCalendarApiException::REJECTED, $message, $status);
    }

    private function getToken(bool $force = false): string
    {
        if ($this->token !== null && $this->token['expires'] > time() + 120) {
            return $this->token['token'];
        }
        if (!$force && $this->token_failure !== null) {
            throw $this->token_failure;
        }

        try {
            $response = PluginGlpisyncCalendarHttp::postForm(
                sprintf(
                    'https://login.microsoftonline.com/%s/oauth2/v2.0/token',
                    rawurlencode($this->settings['tenant_id'])
                ),
                [
                    'grant_type'    => 'client_credentials',
                    'client_id'     => $this->settings['client_id'],
                    'client_secret' => $this->settings['client_secret'],
                    'scope'         => self::SCOPE,
                ]
            );

            $status = $response['status'];
            if (PluginGlpisyncCalendarHttp::isTransient($status)) {
                throw new PluginGlpisyncCalendarApiException(
                    PluginGlpisyncCalendarApiException::UNREACHABLE,
                    sprintf('Microsoft indisponible [%d].', $status),
                    $status
                );
            }
            if ($status < 200 || $status >= 300 || empty($response['json']['access_token'])) {
                $error = (string) (
                    $response['json']['error_description'] ?? $response['json']['error'] ?? 'réponse inattendue'
                );
                // La description Microsoft tient sur plusieurs lignes (trace,
                // horodatage) : la première dit tout.
                $error = trim((string) strtok($error, "\r\n"));
                throw new PluginGlpisyncCalendarApiException(
                    PluginGlpisyncCalendarApiException::CONFIG,
                    sprintf('Microsoft refuse l’application [%d] : %s', $status, $error),
                    $status
                );
            }
        } catch (PluginGlpisyncCalendarApiException $e) {
            $this->token_failure = $e;
            throw $e;
        }

        $this->token_failure = null;
        $this->token = [
            'token'   => (string) $response['json']['access_token'],
            'expires' => time() + max(60, (int) ($response['json']['expires_in'] ?? 0)),
        ];

        return $this->token['token'];
    }

    /**
     * Permissions d'application portées par le jeton (revendication `roles`).
     *
     * @return string[]
     */
    private function getTokenRoles(string $access_token): array
    {
        $parts = explode('.', $access_token);
        if (count($parts) < 2) {
            return [];
        }

        $segment = strtr($parts[1], '-_', '+/');
        $remainder = strlen($segment) % 4;
        if ($remainder > 0) {
            $segment .= str_repeat('=', 4 - $remainder);
        }

        $claims = json_decode((string) base64_decode($segment, true), true);
        if (!is_array($claims) || empty($claims['roles']) || !is_array($claims['roles'])) {
            return [];
        }

        return array_values(array_filter(array_map('strval', $claims['roles'])));
    }
}
