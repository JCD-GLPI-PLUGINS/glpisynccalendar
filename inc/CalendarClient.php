<?php

/**
 * Un agenda d'entreprise dans lequel GLPI lit et écrit au nom d'une
 * application, sans action des techniciens : Outlook (Microsoft 365) ou Google
 * Agenda (Google Workspace). Les comptes personnels n'ont pas leur place ici.
 *
 * Tout échec est une PluginGlpisyncCalendarApiException.
 */
interface PluginGlpisyncCalendarCalendarClient
{
    /** Nom de l'agenda, pour les messages : « Outlook », « Google Agenda ». */
    public function getLabel(): string;

    /**
     * Crée un rendez-vous venu de GLPI.
     *
     * @param array{subject:string,body_html:string,start:string,end:string} $event
     *        `start` et `end` au format `Y-m-d\TH:i:s`, en UTC
     * @return string identifiant du rendez-vous créé
     */
    public function createEvent(string $mailbox, array $event): string;

    /**
     * @param array{subject:string,body_html:string,start:string,end:string} $event
     * @return string identifiant à conserver pour ce rendez-vous (le même, sauf
     *                pour une invitation, dont l'identifiant porte les dernières dates envoyées)
     */
    public function updateEvent(string $mailbox, string $event_id, array $event): string;

    public function deleteEvent(string $mailbox, string $event_id): void;

    /**
     * Rendez-vous de l'agenda sur une période, récurrences développées.
     *
     * Ne sont pas rendus : les rendez-vous annulés et ceux que le technicien a
     * refusés.
     *
     * @param string $from début de la période, `Y-m-d\TH:i:s` en UTC
     * @param string $to   fin de la période, même format
     * @return array<int,array{id:string,subject:string,all_day:bool,start:string,end:string,preview:string,location:string,private:bool}>
     *         rendez-vous normalisés (voir PluginGlpisyncCalendarEventData) ; `private` :
     *         marqué privé, personnel ou confidentiel par le technicien
     */
    public function listEvents(string $mailbox, string $from, string $to): array;

    /**
     * Modifie l'objet et les dates d'un rendez-vous créé DANS L'AGENDA, sans
     * toucher à son contenu : le corps d'une réunion porte souvent son lien de
     * visioconférence.
     *
     * @param array{subject:string,all_day:bool,start:string,end:string} $event rendez-vous normalisé
     */
    public function updateEventFields(string $mailbox, string $event_id, array $event): void;

    /**
     * Le fournisseur accepte-t-il l'application ? Renvoie le message de réussite.
     */
    public function testConnection(): string;

    /**
     * L'application atteint-elle l'agenda de cette adresse ? Lecture seule.
     */
    public function testAccess(string $mailbox): string;
}
