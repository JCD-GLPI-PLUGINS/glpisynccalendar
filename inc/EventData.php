<?php

/**
 * Forme commune d'un rendez-vous, entre GLPI et les agendas.
 *
 * Un rendez-vous « normalisé » est un tableau :
 *   - `subject` objet (250 caractères au plus) ;
 *   - `all_day` vrai pour un rendez-vous sur la journée ;
 *   - `start`, `end` : `Y-m-d\TH:i:s` en UTC, ou `Y-m-d` (fin exclue) si `all_day`.
 *
 * Son empreinte sert à savoir de quel côté il a changé depuis la dernière
 * synchronisation : elle doit donc donner le même résultat qu'il soit lu dans
 * l'agenda ou relu dans GLPI.
 */
class PluginGlpisyncCalendarEventData
{
    public const NO_SUBJECT = '(Sans titre)';

    /**
     * @param array<string,mixed> $event
     */
    public static function hash(array $event): string
    {
        return hash('sha256', (string) json_encode(
            [(string) $event['subject'], (bool) $event['all_day'], (string) $event['start'], (string) $event['end']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    public static function subject(string $subject): string
    {
        $subject = trim(preg_replace('/\s+/u', ' ', $subject) ?? $subject);

        return $subject === '' ? self::NO_SUBJECT : mb_substr($subject, 0, 250);
    }

    /**
     * Fuseau des dates lues ou écrites en base : celui de PHP, que GLPI règle
     * en même temps que celui de la session MySQL (`DBmysql::setTimezone`).
     */
    private static function localZone(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get());
    }

    /**
     * Début et fin d'un élément GLPI, ou null s'il n'est pas planifié.
     *
     * @param array<string,mixed> $fields
     * @return array{0:DateTimeImmutable,1:DateTimeImmutable}|null
     */
    public static function period(array $fields): ?array
    {
        $begin = trim((string) ($fields['begin'] ?? ''));
        $end = trim((string) ($fields['end'] ?? ''));
        if ($begin === '' || $end === '') {
            return null;
        }

        try {
            $start = new DateTimeImmutable($begin, self::localZone());
            $stop = new DateTimeImmutable($end, self::localZone());
        } catch (Throwable $e) {
            return null;
        }

        if ($start >= $stop) {
            $stop = $start->modify(sprintf(
                '+%d minutes',
                PluginGlpisyncCalendarConstants::DEFAULT_DURATION_MINUTES
            ));
        }

        return [$start, $stop];
    }

    /**
     * @param array{0:DateTimeImmutable,1:DateTimeImmutable} $period
     * @return array{start:string,end:string}
     */
    public static function periodToUtc(array $period): array
    {
        $utc = new DateTimeZone('UTC');

        return [
            'start' => $period[0]->setTimezone($utc)->format('Y-m-d\TH:i:s'),
            'end'   => $period[1]->setTimezone($utc)->format('Y-m-d\TH:i:s'),
        ];
    }

    /**
     * Événement de planning GLPI vu comme un rendez-vous normalisé.
     *
     * De minuit à minuit (heure locale) : c'est un rendez-vous sur la journée.
     *
     * @param array<string,mixed> $fields
     * @return array{subject:string,all_day:bool,start:string,end:string}|null
     */
    public static function fromPlanningEvent(array $fields): ?array
    {
        $period = self::period($fields);
        if ($period === null) {
            return null;
        }

        $subject = self::subject((string) ($fields['name'] ?? ''));
        if ($period[0]->format('H:i:s') === '00:00:00' && $period[1]->format('H:i:s') === '00:00:00') {
            return [
                'subject' => $subject,
                'all_day' => true,
                'start'   => $period[0]->format('Y-m-d'),
                'end'     => $period[1]->format('Y-m-d'),
            ];
        }

        return ['subject' => $subject, 'all_day' => false] + self::periodToUtc($period);
    }

    /**
     * Dates GLPI (heure locale) d'un rendez-vous normalisé.
     *
     * @param array<string,mixed> $event
     * @return array{begin:string,end:string}|null
     */
    public static function toGlpiPeriod(array $event): ?array
    {
        try {
            if (!empty($event['all_day'])) {
                // Une journée est une date, pas un instant : aucun décalage horaire.
                $start = new DateTimeImmutable((string) $event['start'] . ' 00:00:00', self::localZone());
                $stop = new DateTimeImmutable((string) $event['end'] . ' 00:00:00', self::localZone());
            } else {
                $utc = new DateTimeZone('UTC');
                $start = (new DateTimeImmutable((string) $event['start'], $utc))->setTimezone(self::localZone());
                $stop = (new DateTimeImmutable((string) $event['end'], $utc))->setTimezone(self::localZone());
            }
        } catch (Throwable $e) {
            return null;
        }

        if ($start >= $stop) {
            return null;
        }

        return ['begin' => $start->format('Y-m-d H:i:s'), 'end' => $stop->format('Y-m-d H:i:s')];
    }
}
