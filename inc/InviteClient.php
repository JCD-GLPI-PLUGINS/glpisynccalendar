<?php

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\Multipart\AlternativePart;
use Symfony\Component\Mime\Part\TextPart;

/**
 * Invitation par e-mail : GLPI n'accède à AUCUN agenda.
 *
 * Le technicien reçoit, par la messagerie de GLPI, une invitation de calendrier
 * standard (iCalendar, RFC 5545/5546) qu'Outlook et Google Agenda savent
 * afficher et inscrire à l'agenda. Rien n'est écrit, lu ni supprimé chez lui
 * par GLPI : c'est sa messagerie qui traite l'invitation.
 *
 *  - création     : invitation (`METHOD:REQUEST`) ;
 *  - modification : la MÊME invitation renvoyée (même `UID`, `SEQUENCE` plus
 *    grand) — l'agenda met à jour le rendez-vous, il n'en crée pas un second ;
 *  - suppression  : annulation (`METHOD:CANCEL`) du même rendez-vous.
 *
 * Aucune réponse n'est demandée (`RSVP=FALSE`) : un « Accepté » renvoyé à
 * l'adresse de GLPI pourrait y devenir un ticket.
 *
 * L'identifiant gardé dans la table de correspondance contient ce qu'il faut
 * pour annuler plus tard : l'UID, et l'objet et les dates du dernier envoi.
 */
class PluginGlpisyncCalendarInviteClient implements PluginGlpisyncCalendarCalendarClient
{
    /** 1er janvier 2026 (UTC) : origine du numéro de version des invitations. */
    private const SEQUENCE_EPOCH = 1767225600;

    /**
     * Envoi de remplacement, pour les essais hors ligne.
     *
     * @var (callable(array{to:string,subject:string,text:string,html:string,ics:string,method:string}):void)|null
     */
    public static $sender = null;

    public function getLabel(): string
    {
        return 'Invitation';
    }

    public function createEvent(string $mailbox, array $event): string
    {
        $uid = bin2hex(random_bytes(16)) . '@glpi-sync-calendar';
        $this->send($mailbox, $uid, $event, 'REQUEST');

        return self::pack($uid, $event);
    }

    public function updateEvent(string $mailbox, string $event_id, array $event): string
    {
        $uid = self::unpack($event_id)['uid'];
        $this->send($mailbox, $uid, $event, 'REQUEST');

        return self::pack($uid, $event);
    }

    public function deleteEvent(string $mailbox, string $event_id): void
    {
        $last = self::unpack($event_id);
        $this->send($mailbox, $last['uid'], [
            'subject'   => $last['subject'],
            'body_html' => '',
            'start'     => $last['start'],
            'end'       => $last['end'],
        ], 'CANCEL');
    }

    public function listEvents(string $mailbox, string $from, string $to): array
    {
        // Une invitation ne donne aucun accès à l'agenda : rien à lire.
        return [];
    }

    public function updateEventFields(string $mailbox, string $event_id, array $event): void
    {
        throw new PluginGlpisyncCalendarApiException(
            PluginGlpisyncCalendarApiException::REJECTED,
            'Une invitation ne permet pas de modifier un rendez-vous créé dans l’agenda.'
        );
    }

    public function testConnection(): string
    {
        $sender = self::getSender();

        return sprintf(
            'Les invitations partiront de %s, par la messagerie de GLPI. Aucun accès aux agendas n’est utilisé.',
            $sender['email']
        );
    }

    public function testAccess(string $mailbox): string
    {
        // Une vraie invitation, pour un quart d'heure le lendemain : c'est le seul
        // moyen de voir comment la messagerie du technicien la traite.
        $start = (new DateTimeImmutable('tomorrow 09:00', new DateTimeZone(date_default_timezone_get())))
            ->setTimezone(new DateTimeZone('UTC'));
        $this->send($mailbox, bin2hex(random_bytes(16)) . '@glpi-sync-calendar', [
            'subject'   => PluginGlpisyncCalendarConstants::SUBJECT_PREFIX . 'Invitation de test (à refuser ou supprimer)',
            'body_html' => '<p>Invitation de test envoyée par GLPI Sync Calendar. Vous pouvez la refuser ou la supprimer.</p>',
            'start'     => $start->format('Y-m-d\TH:i:s'),
            'end'       => $start->modify('+15 minutes')->format('Y-m-d\TH:i:s'),
        ], 'REQUEST');

        return 'Invitation de test envoyée à ' . $mailbox
            . ' : vérifiez qu’elle arrive dans sa messagerie et s’inscrit à son agenda.';
    }

    // ======================================================================
    //  Identifiant gardé dans la table de correspondance
    // ======================================================================

    /**
     * @param array<string,mixed> $event
     */
    private static function pack(string $uid, array $event): string
    {
        return (string) json_encode([
            'uid'     => $uid,
            'subject' => (string) $event['subject'],
            'start'   => (string) $event['start'],
            'end'     => (string) $event['end'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array{uid:string,subject:string,start:string,end:string}
     */
    private static function unpack(string $event_id): array
    {
        $data = json_decode($event_id, true);
        if (!is_array($data) || empty($data['uid']) || empty($data['start']) || empty($data['end'])) {
            // Rien à annuler : la correspondance ne désigne pas une invitation.
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::EVENT_GONE,
                'Invitation introuvable.'
            );
        }

        return [
            'uid'     => (string) $data['uid'],
            'subject' => (string) ($data['subject'] ?? ''),
            'start'   => (string) $data['start'],
            'end'     => (string) $data['end'],
        ];
    }

    // ======================================================================
    //  Envoi
    // ======================================================================

    /**
     * Expéditeur des invitations : l'adresse « sans réponse » de GLPI si elle
     * existe, sinon son adresse d'expédition.
     *
     * @return array{email:string,name:string}
     * @throws PluginGlpisyncCalendarApiException messagerie de GLPI non utilisable
     */
    public static function getSender(): array
    {
        global $CFG_GLPI;

        if (empty($CFG_GLPI['use_notifications']) || empty($CFG_GLPI['notifications_mailing'])) {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::CONFIG,
                'Invitation : l’envoi de mails est désactivé dans GLPI (Configuration > Notifications).'
            );
        }

        $sender = @Config::getEmailSender(null, true);
        $email = trim((string) ($sender['email'] ?? ''));
        if ($email === '') {
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::CONFIG,
                'Invitation : aucune adresse d’expédition n’est définie dans GLPI (Configuration > Notifications).'
            );
        }

        return ['email' => $email, 'name' => trim((string) ($sender['name'] ?? '')) ?: 'GLPI'];
    }

    /**
     * @param array{subject:string,body_html:string,start:string,end:string} $event
     * @param string $method REQUEST (invitation, mise à jour) ou CANCEL (annulation)
     */
    private function send(string $mailbox, string $uid, array $event, string $method): void
    {
        $sender = self::getSender();
        $cancel = $method === 'CANCEL';

        $subject = ($cancel ? 'Annulé : ' : '') . $event['subject'];
        $html = $cancel
            ? '<p>Ce rendez-vous est annulé dans GLPI.</p>'
            : $event['body_html'];
        $text = self::toText($html);
        $ics = self::buildCalendar($uid, $event, $method, $sender, $mailbox, $text);

        if (self::$sender !== null) {
            (self::$sender)([
                'to' => $mailbox, 'subject' => $subject, 'text' => $text, 'html' => $html,
                'ics' => $ics, 'method' => $method,
            ]);
            return;
        }

        try {
            $mailer = new GLPIMailer();
            self::fillEmail($mailer->getEmail(), $sender, $mailbox, $subject, $text, $html, $ics, $method);
            $sent = $mailer->send();
            $error = $sent ? '' : (string) $mailer->getError();
        } catch (Throwable $e) {
            $sent = false;
            $error = $e->getMessage();
        }

        if (!$sent) {
            // Messagerie en panne ou refus du serveur : l'élément attend et repart seul.
            throw new PluginGlpisyncCalendarApiException(
                PluginGlpisyncCalendarApiException::UNREACHABLE,
                'Invitation non envoyée à ' . $mailbox . ' : ' . ($error !== '' ? $error : 'erreur de messagerie') . '.'
            );
        }
    }

    /**
     * Compose le message : texte, HTML, et l'invitation elle-même en troisième
     * forme du même contenu (`text/calendar; method=…`). C'est cette partie que
     * les messageries reconnaissent comme une invitation — une simple pièce
     * jointe .ics ne serait qu'un fichier à ouvrir.
     *
     * @param array{email:string,name:string} $sender
     */
    public static function fillEmail(
        Email $email,
        array $sender,
        string $mailbox,
        string $subject,
        string $text,
        string $html,
        string $ics,
        string $method
    ): Email {
        $calendar = new class ($ics, 'utf-8', 'calendar', 'base64') extends TextPart {
            public string $method = 'REQUEST';

            public function getPreparedHeaders(): \Symfony\Component\Mime\Header\Headers
            {
                $headers = parent::getPreparedHeaders();
                $headers->setHeaderParameter('Content-Type', 'method', $this->method);

                return $headers;
            }
        };
        $calendar->method = $method;

        $email->from(new Address($sender['email'], $sender['name']))
            ->to(new Address($mailbox))
            ->subject($subject);
        $email->setBody(new AlternativePart(
            new TextPart($text !== '' ? $text : $subject, 'utf-8', 'plain'),
            new TextPart($html !== '' ? $html : htmlspecialchars($subject, ENT_QUOTES), 'utf-8', 'html'),
            $calendar
        ));

        return $email;
    }

    // ======================================================================
    //  Invitation au format iCalendar
    // ======================================================================

    /**
     * @param array{subject:string,body_html:string,start:string,end:string} $event
     * @param array{email:string,name:string} $sender
     */
    public static function buildCalendar(
        string $uid,
        array $event,
        string $method,
        array $sender,
        string $mailbox,
        string $text
    ): string {
        $stamp = static fn (string $utc): string => str_replace(['-', ':'], '', $utc) . 'Z';
        $cancel = $method === 'CANCEL';

        $lines = [
            'BEGIN:VCALENDAR',
            'PRODID:-//GLPI Sync Calendar//FR',
            'VERSION:2.0',
            'CALSCALE:GREGORIAN',
            'METHOD:' . $method,
            'BEGIN:VEVENT',
            'UID:' . $uid,
            // Toujours plus grand que celui de l'envoi précédent : c'est ce qui fait
            // d'un nouvel envoi une mise à jour, et non un second rendez-vous.
            'SEQUENCE:' . max(1, time() - self::SEQUENCE_EPOCH),
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $stamp($event['start']),
            'DTEND:' . $stamp($event['end']),
            'SUMMARY:' . self::escape($event['subject']),
            'ORGANIZER;CN=' . self::quote($sender['name']) . ':mailto:' . $sender['email'],
            'ATTENDEE;CUTYPE=INDIVIDUAL;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:' . $mailbox,
            'STATUS:' . ($cancel ? 'CANCELLED' : 'CONFIRMED'),
            'TRANSP:OPAQUE',
        ];
        if (!$cancel && $text !== '') {
            $lines[] = 'DESCRIPTION:' . self::escape($text);
            // Outlook affiche de préférence cette version, avec ses liens cliquables.
            $lines[] = 'X-ALT-DESC;FMTTYPE=text/html:' . self::escape(
                '<html><body>' . str_replace(["\r", "\n"], '', $event['body_html']) . '</body></html>'
            );
        }
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /** Texte d'une propriété iCalendar. */
    private static function escape(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $value
        );
    }

    /** Valeur d'un paramètre iCalendar (nom de l'organisateur). */
    private static function quote(string $value): string
    {
        return '"' . str_replace(['"', "\r", "\n"], ["'", ' ', ' '], $value) . '"';
    }

    /**
     * Une ligne iCalendar ne dépasse pas 75 octets : la suite se place sur la
     * ligne suivante, après une espace. La coupe ne tombe jamais au milieu d'un
     * caractère accentué.
     */
    private static function fold(string $line): string
    {
        $out = '';
        $limit = 75;
        while (strlen($line) > $limit) {
            $chunk = mb_strcut($line, 0, $limit, 'UTF-8');
            $out .= $chunk . "\r\n ";
            $line = substr($line, strlen($chunk));
            $limit = 74;
        }

        return $out . $line;
    }

    /**
     * Version texte d'un contenu HTML simple : un lien « libellé » devient
     * « libellé : adresse », pour rester utilisable sans mise en forme.
     */
    public static function toText(string $html): string
    {
        $text = preg_replace_callback(
            '~<a\s[^>]*href="([^"]*)"[^>]*>(.*?)</a>~is',
            static fn (array $m): string => trim(strip_tags($m[2])) . ' : ' . html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $html
        ) ?? $html;
        $text = preg_replace('~<br\s*/?>|</p>~i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\n{3,}/', "\n\n", str_replace(["\r\n", "\r"], "\n", $text)));
    }
}
