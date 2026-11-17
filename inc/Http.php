<?php

/**
 * Échec d'un appel à Microsoft ou à Google, classé par NATURE.
 *
 * C'est la nature — et non le code HTTP, qui n'a pas le même sens chez les deux
 * fournisseurs — qui décide de ce que devient l'élément dans la file
 * (voir PluginGlpisyncCalendarSyncService::failure).
 */
class PluginGlpisyncCalendarApiException extends RuntimeException
{
    /** Connexion non renseignée ou identifiants refusés : à corriger dans la configuration. */
    public const CONFIG = 'config';

    /** Service injoignable, en panne ou qui demande de ralentir. */
    public const UNREACHABLE = 'unreachable';

    /** Le fournisseur refuse l'accès à l'agenda : droit à accorder chez lui. */
    public const DENIED = 'denied';

    /** Aucune boîte ou aucun compte pour cette adresse. */
    public const MAILBOX_NOT_FOUND = 'mailbox_not_found';

    /** Le rendez-vous visé n'existe plus (supprimé dans l'agenda). */
    public const EVENT_GONE = 'event_gone';

    /** Demande refusée pour une autre raison. */
    public const REJECTED = 'rejected';

    private string $kind;

    public function __construct(string $kind, string $message, int $code = 0)
    {
        parent::__construct($message, $code);
        $this->kind = $kind;
    }

    public function getKind(): string
    {
        return $this->kind;
    }
}

class PluginGlpisyncCalendarHttp
{
    /**
     * Transport de remplacement, pour les essais hors ligne.
     *
     * @var (callable(string,string,array,?string):array{status:int,body:string})|null
     */
    public static $transport = null;

    /**
     * @param string[] $headers
     * @return array{status:int,body:string,json:array<string,mixed>}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (self::$transport !== null) {
            $response = (self::$transport)($method, $url, $headers, $body);
        } else {
            $response = self::curl($method, $url, $headers, $body);
        }

        $json = json_decode((string) $response['body'], true);

        return [
            'status' => (int) $response['status'],
            'body'   => (string) $response['body'],
            'json'   => is_array($json) ? $json : [],
        ];
    }

    /**
     * @param array<string,string> $fields
     * @return array{status:int,body:string,json:array<string,mixed>}
     */
    public static function postForm(string $url, array $fields): array
    {
        return self::request(
            'POST',
            $url,
            ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            http_build_query($fields, '', '&', PHP_QUERY_RFC3986)
        );
    }

    /**
     * @param array<string,mixed>|null $payload
     * @param string[] $extra_headers
     * @return array{status:int,body:string,json:array<string,mixed>}
     */
    public static function json(
        string $method,
        string $url,
        string $access_token,
        ?array $payload = null,
        array $extra_headers = []
    ): array {
        $headers = array_merge(['Authorization: Bearer ' . $access_token, 'Accept: application/json'], $extra_headers);
        $body = null;
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return self::request($method, $url, $headers, $body);
    }

    /** Statuts qui disent « réessayez plus tard », pas « non ». */
    public static function isTransient(int $status): bool
    {
        return $status === 408 || $status === 429 || $status >= 500;
    }

    /**
     * @param string[] $headers
     * @return array{status:int,body:string}
     */
    private static function curl(string $method, string $url, array $headers, ?string $body): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::UNREACHABLE,
                'Impossible d’initialiser cURL.'
            );
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::UNREACHABLE,
                'Service injoignable : ' . $error
            );
        }

        return ['status' => $status, 'body' => (string) $raw];
    }
}
