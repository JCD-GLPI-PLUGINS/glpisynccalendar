<?php

/**
 * Documentation de configuration.
 *
 * Une seule fenêtre, avec un onglet par sujet (démarrage, Outlook avec une
 * application dédiée ou celle d'OAuthSSO, limitation de l'accès à un groupe,
 * Google Agenda, invitation par e-mail) et une recherche qui filtre les
 * paragraphes de tous les onglets.
 *
 * Les boutons « Comment configurer ? » l'ouvrent sur le bon onglet ; un test en
 * échec l'ouvre sur le paragraphe qui explique l'erreur.
 *
 * Aucune logique de connexion ici : seulement des textes, et la correspondance
 * entre une erreur renvoyée par Microsoft ou Google et le paragraphe qui
 * l'explique.
 */
class PluginGlpisyncCalendarHelp
{
    private const DOMAIN = 'glpisynccalendar';

    /** Entrée d'aide « pas d'erreur précise, lire depuis le début ». */
    public const ITEM_START = 'start';

    /** Entrée d'aide « voir le bloc des erreurs courantes ». */
    public const ITEM_ERRORS = 'errors';

    /** Identifiant de la fenêtre de documentation. */
    public const MODAL_ID = 'glpisync-doc';

    public const TAB_START = 'start';
    public const TAB_SETTINGS = 'settings';
    public const TAB_OWN = 'own';
    public const TAB_OAUTHSSO = 'oauthsso';
    public const TAB_SCOPE = 'scope';
    public const TAB_GOOGLE = 'google';
    public const TAB_INVITE = 'invite';

    // ======================================================================
    //  Petits outils de mise en forme
    // ======================================================================

    /**
     * Texte traduisible, échappé, où chaque `%s` reçoit un fragment HTML déjà sûr.
     */
    private static function t(string $text, string ...$html): string
    {
        return vsprintf(htmlescape(__($text, self::DOMAIN)), $html);
    }

    private static function code(string $value): string
    {
        return '<code>' . htmlescape($value) . '</code>';
    }

    private static function strong(string $text): string
    {
        return '<strong>' . htmlescape(__($text, self::DOMAIN)) . '</strong>';
    }

    /**
     * @param string[] $items fragments HTML
     */
    private static function items(array $items): string
    {
        return "<ul class='mb-0'><li>" . implode('</li><li>', $items) . '</li></ul>';
    }

    /**
     * Étapes à suivre dans l'ordre.
     *
     * @param string[] $items fragments HTML
     */
    private static function steps(array $items): string
    {
        return "<ol class='mb-0'><li class='mb-2'>" . implode("</li><li class='mb-2'>", $items) . '</li></ol>';
    }

    /**
     * Commande à recopier, avec son bouton « Copier ».
     */
    private static function command(string ...$lines): string
    {
        $copy = htmlescape(__('Copier', self::DOMAIN));

        return "<div class='position-relative my-2 border rounded bg-surface-secondary'>"
            . "<pre class='m-0 p-2 pe-5 bg-transparent text-reset' style='white-space:pre-wrap;word-break:break-word'><code>"
            . htmlescape(implode("\n", $lines)) . "</code></pre>"
            . "<button type='button' class='btn btn-sm btn-icon position-absolute top-0 end-0 m-1' "
            . "data-glpisync-doc-copy title='" . $copy . "' aria-label='" . $copy . "'>"
            . "<i class='ti ti-copy'></i></button></div>";
    }

    /**
     * @param string[] $head titres de colonnes (texte)
     * @param array<int,string[]> $rows cellules (fragments HTML)
     */
    private static function table(array $head, array $rows): string
    {
        $html = "<div class='table-responsive'><table class='table table-sm table-vcenter mb-0'><thead><tr>";
        foreach ($head as $cell) {
            $html .= '<th>' . htmlescape(__($cell, self::DOMAIN)) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . implode('</td><td>', $row) . '</td></tr>';
        }

        return $html . '</tbody></table></div>';
    }

    /**
     * Lien qui ouvre un autre onglet de la documentation.
     */
    private static function tabLink(string $tab, string $label): string
    {
        return "<a href='#' data-glpisync-doc-goto='" . htmlescape($tab) . "'>"
            . htmlescape(__($label, self::DOMAIN)) . '</a>';
    }

    /**
     * Paragraphe numéroté : l'unité que la recherche affiche ou masque.
     *
     * @param string $item nom du paragraphe, quand un bouton de la page doit pouvoir l'ouvrir
     */
    private static function section(int $number, string $title, string $body, string $item = ''): string
    {
        return "<section data-glpisync-doc-section"
            . ($item !== '' ? " data-glpisync-help-item='" . htmlescape($item) . "'" : '')
            . "><h4 class='mt-4 mb-2'>" . $number . '. '
            . htmlescape(__($title, self::DOMAIN)) . '</h4>' . $body . '</section>';
    }

    /**
     * Bloc repliable des erreurs courantes.
     *
     * @param string $id identifiant unique du bloc dans la page
     * @param array<string,array{0:string,1:string}> $errors clé => [titre, explication HTML]
     */
    private static function errors(string $id, array $errors): string
    {
        $html = "<div class='accordion' id='" . htmlescape($id) . "' data-glpisync-help-item='" . self::ITEM_ERRORS . "'>";
        foreach ($errors as $key => [$title, $body]) {
            $pane = $id . '-' . $key;
            $html .= "<div class='accordion-item' data-glpisync-help-item='" . htmlescape($key) . "'>"
                . "<div class='accordion-header'><button class='accordion-button collapsed' type='button' "
                . "data-bs-toggle='collapse' data-bs-target='#" . htmlescape($pane) . "' aria-expanded='false'>"
                . "<span>" . $title . "</span>"
                . "<span class='accordion-button-toggle'><i class='ti ti-chevron-down'></i></span></button></div>"
                . "<div id='" . htmlescape($pane) . "' class='accordion-collapse collapse' data-bs-parent='#"
                . htmlescape($id) . "'><div class='accordion-body'>" . $body . "</div></div>"
                . "</div>";
        }

        return $html . '</div>';
    }

    // ======================================================================
    //  Boutons
    // ======================================================================

    /**
     * Bouton d'aide d'un bloc de la page : ouvre la documentation sur un onglet
     * (celui d'une méthode, ou `settings`) et, si demandé, sur un paragraphe.
     */
    public static function button(string $open, string $label = 'Comment configurer ?', string $item = ''): string
    {
        return "<button type='button' class='btn btn-sm btn-outline-secondary' data-bs-toggle='modal' "
            . "data-bs-target='#" . self::MODAL_ID . "' data-glpisync-doc-open='" . htmlescape($open) . "'"
            . ($item !== '' ? " data-glpisync-help-open='" . htmlescape($item) . "'" : '') . ">"
            . "<i class='ti ti-help me-1'></i>" . htmlescape(__($label, self::DOMAIN)) . "</button>";
    }

    /**
     * Bouton « Documentation » : ouvre la documentation sur son premier onglet.
     */
    public static function documentationButton(): string
    {
        return "<button type='button' class='btn btn-outline-primary' data-bs-toggle='modal' "
            . "data-bs-target='#" . self::MODAL_ID . "' data-glpisync-doc-open='" . self::TAB_START . "'>"
            . "<i class='ti ti-book me-1'></i>" . htmlescape(__('Documentation', self::DOMAIN)) . "</button>";
    }

    // ======================================================================
    //  Fenêtre
    // ======================================================================

    /**
     * @param array<int,array{name:string,client_id:string,tenant_id:string}> $oauthsso_apps
     *        applications Microsoft actives d'OAuthSSO
     * @param string $google_client_id ID client du compte de service enregistré, ou ''
     * @param string $microsoft_client_id ID client de l'application Entra utilisée, ou ''
     */
    public static function renderModals(array $oauthsso_apps, string $google_client_id, string $microsoft_client_id = ''): void
    {
        $tabs = [
            self::TAB_START    => ['Démarrage', self::start()],
            self::TAB_SETTINGS => ['Réglages', self::settings()],
            self::TAB_OWN      => ['Outlook : application dédiée', self::microsoftOwn()],
            self::TAB_OAUTHSSO => ['Outlook : OAuthSSO', self::microsoftOauthsso($oauthsso_apps)],
            self::TAB_SCOPE    => ['Outlook : limiter l’accès', self::microsoftScopeGuide($microsoft_client_id)],
            self::TAB_GOOGLE   => ['Google Agenda', self::google($google_client_id)],
            self::TAB_INVITE   => ['Invitation par e-mail', self::invite()],
        ];

        $nav = '';
        $panes = '';
        $first = true;
        foreach ($tabs as $key => [$label, $body]) {
            $pane = self::MODAL_ID . '-pane-' . $key;
            $nav .= "<li class='nav-item' role='presentation'><button class='nav-link" . ($first ? ' active' : '')
                . "' type='button' role='tab' style='padding-left:.6rem;padding-right:.6rem' "
                . "data-bs-toggle='tab' data-bs-target='#" . $pane . "' "
                . "data-glpisync-doc-tab='" . $key . "'>" . htmlescape(__($label, self::DOMAIN))
                . "<span class='badge bg-primary text-white ms-1 d-none' data-glpisync-doc-badge></span></button></li>";
            $panes .= "<div class='tab-pane fade" . ($first ? ' show active' : '') . "' id='" . $pane
                . "' role='tabpanel' data-glpisync-doc-pane='" . $key . "'>"
                . "<div class='alert alert-info mt-3 mb-0 d-none' data-glpisync-doc-empty>"
                . htmlescape(__('Rien dans cet onglet pour cette recherche.', self::DOMAIN)) . "</div>"
                . $body . "</div>";
            $first = false;
        }

        $hint = __('La recherche porte sur tous les onglets.', self::DOMAIN);
        $texts = json_encode([
            'hint'  => $hint,
            'none'  => __('Aucun résultat. Essayez un autre mot, un code d’erreur ou le nom d’une commande.', self::DOMAIN),
            'found' => __('%1 résultat(s) dans %2 onglet(s)', self::DOMAIN),
            'copy'  => __('Copier', self::DOMAIN),
            'copied' => __('Copié', self::DOMAIN),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $id = self::MODAL_ID;
        $search = htmlescape(__('Rechercher : un mot, un code d’erreur, une commande…', self::DOMAIN));
        $clear = htmlescape(__('Effacer', self::DOMAIN));
        $close = htmlescape(__('Fermer', self::DOMAIN));

        echo "<div class='modal fade' id='" . $id . "' tabindex='-1' aria-hidden='true' aria-labelledby='" . $id . "-title' "
            . "data-glpisync-doc-texts='" . htmlescape((string) $texts) . "'>"
            // Plus large que la taille « xl » de GLPI : les sept onglets tiennent sur une ligne.
            . "<div class='modal-dialog modal-xl modal-dialog-scrollable' "
            . "style='--tblr-modal-width:min(1320px, calc(100vw - 3rem))'><div class='modal-content'>"
            . "<div class='modal-header'><h5 class='modal-title' id='" . $id . "-title'>"
            . "<i class='ti ti-book me-2'></i>" . htmlescape(__('Documentation de configuration', self::DOMAIN)) . "</h5>"
            . "<button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='" . $close . "'></button></div>"
            // Recherche et onglets : hors de la zone qui défile, donc toujours visibles.
            . "<div class='px-4 pt-3 flex-shrink-0'>"
            . "<div class='input-group'>"
            . "<span class='input-group-text'><i class='ti ti-search'></i></span>"
            . "<input type='text' class='form-control' data-glpisync-doc-search autocomplete='off' spellcheck='false' "
            . "placeholder='" . $search . "' aria-label='" . $search . "'>"
            . "<button type='button' class='btn' data-glpisync-doc-clear>" . $clear . "</button>"
            . "</div>"
            . "<div class='small text-secondary mt-2' role='status' data-glpisync-doc-status>" . htmlescape($hint) . "</div>"
            . "<style>.nav.glpisync-doc-tabs .nav-link { color: var(--tblr-secondary, #6c757d); padding-left: .75rem; padding-right: .75rem; } .nav.glpisync-doc-tabs .nav-item + .nav-item { margin-left: 0; } .nav.glpisync-doc-tabs .nav-link:hover, .nav.glpisync-doc-tabs .nav-link:focus { color: var(--tblr-body-color); } .nav.glpisync-doc-tabs .nav-link.active { color: var(--tblr-body-color); font-weight: 600; }</style><ul class='nav nav-tabs nav-bordered glpisync-doc-tabs mt-3' role='tablist'>" . $nav . "</ul>"
            . "</div>"
            . "<div class='modal-body pt-0' style='min-height:55vh'><div class='tab-content'>" . $panes . "</div></div>"
            . "<div class='modal-footer'><button type='button' class='btn btn-primary' data-bs-dismiss='modal'>"
            . $close . "</button></div>"
            . "</div></div></div>";

        self::renderScript();
    }

    // ---------------------------------------------------------------------
    //  Bien démarrer
    // ---------------------------------------------------------------------

    private static function start(): string
    {
        return self::section(1, 'Choisir une méthode', self::table(
            ['Méthode', 'Ce que fait GLPI', 'Sens possibles', 'À préparer chez le fournisseur'],
            [
                [
                    self::strong('Outlook — Microsoft 365'),
                    self::t('Écrit directement dans le calendrier du technicien.'),
                    self::t('Les trois'),
                    self::t('Une application Entra et une permission.'),
                ],
                [
                    self::strong('Google Agenda — Google Workspace'),
                    self::t('Écrit directement dans l’agenda du technicien.'),
                    self::t('Les trois'),
                    self::t('Un compte de service autorisé sur le domaine.'),
                ],
                [
                    self::strong('Invitation par e-mail'),
                    self::t('Envoie une invitation ; n’accède à aucun agenda.'),
                    self::t('GLPI → agenda seulement'),
                    self::t('Rien : la messagerie de GLPI suffit.'),
                ],
            ]
        ) . "<div class='mt-2'>" . self::items([
            self::t('Les trois méthodes peuvent servir en même temps ; un technicien n’est rattaché qu’à une seule.'),
            self::t('Une méthode sans technicien n’a pas besoin d’être renseignée.'),
            self::t('Comptes d’entreprise uniquement : pas de compte Outlook.com ni Gmail personnel.'),
        ]) . '</div>')
            . self::section(2, 'L’ordre des opérations', self::steps([
                self::t('Préparez le fournisseur en suivant l’onglet de la méthode choisie.'),
                self::t('Dans GLPI, remplissez le bloc de la méthode, puis « Enregistrer ».'),
                self::t('Cliquez « Tester la connexion » : le message doit être vert.'),
                self::t('Ajoutez les techniciens dans la liste du bloc, puis « Enregistrer ».'),
                self::t('Dans « 3. Suivi », cliquez « Tester l’accès » sur un technicien.'),
                self::t('Planifiez une tâche de ticket pour ce technicien : elle arrive dans son agenda en quelques minutes, au passage suivant de la tâche automatique.'),
                self::t(
                    'Outlook seulement, conseillé : limitez l’application aux seuls techniciens (%s).',
                    self::tabLink(self::TAB_SCOPE, 'onglet « Outlook : limiter l’accès »')
                ),
            ]))
            . self::section(3, 'Pour chaque technicien', self::items([
                self::t('Son adresse mail principale dans GLPI doit être celle de son compte Microsoft 365 ou Google Workspace.'),
                self::t('Une tâche sans dates, ou attribuée à un groupe, ne crée rien dans l’agenda.'),
                self::t('Le retirer d’une liste n’efface rien dans son agenda.'),
            ]))
            . self::section(4, 'En cas d’erreur', self::items([
                self::t('Un test en échec affiche « Voir la solution » : le bouton ouvre cette documentation sur le paragraphe concerné.'),
                self::t(
                    'La recherche, en haut de cette fenêtre, accepte un mot, un code d’erreur (%s, %s) ou une commande (%s).',
                    self::code('AADSTS7000215'),
                    self::code('unauthorized_client'),
                    self::code('New-ManagementScope')
                ),
                self::t('Le tableau « 3. Suivi » garde la dernière erreur de chaque technicien.'),
            ]));
    }

    // ---------------------------------------------------------------------
    //  Réglages de la partie « 1. Ce qui est synchronisé »
    // ---------------------------------------------------------------------

    private static function settings(): string
    {
        return self::section(1, 'Sens de synchronisation', self::items([
            self::t(
                '%s : une tâche de ticket ou un événement de planning planifié (avec des dates) apparaît dans l’agenda du technicien. Rien ne revient de l’agenda.',
                self::strong('GLPI → agenda')
            ),
            self::t(
                '%s : les rendez-vous de son agenda professionnel (d’hier à 60 jours) apparaissent dans son planning GLPI. GLPI n’écrit rien dans l’agenda.',
                self::strong('Agenda → GLPI')
            ),
            self::t(
                '%s : un rendez-vous déplacé d’un côté l’est aussi de l’autre ; déplacer dans l’agenda une tâche de ticket change ses dates, et donc sa durée, dans GLPI.',
                self::strong('Les deux sens')
            ),
            self::t('Ce réglage concerne les techniciens reliés à Outlook ou à Google Agenda. Une invitation par e-mail, elle, ne va que de GLPI vers le technicien.'),
        ]), 'direction')
            . self::section(2, 'Rendez-vous privés', self::items([
                self::t('Concerne les rendez-vous que le technicien a marqués « privé », « personnel » ou « confidentiel » dans son agenda, quand GLPI lit les agendas (sens « Agenda → GLPI » ou « Les deux sens »).'),
                self::t(
                    '%s : le créneau apparaît dans GLPI sous le nom « %s », sans titre, lieu ni contenu. Il n’est pas modifiable depuis GLPI.',
                    self::strong('Occupé'),
                    htmlescape(PluginGlpisyncCalendarConstants::PRIVATE_SUBJECT)
                ),
                self::t('%s : rien n’apparaît dans GLPI ; le créneau y semble libre.', self::strong('Ne pas importer')),
                self::t('%s : titre et contenu visibles dans le planning GLPI.', self::strong('Tout importer')),
            ]), 'private')
            . self::section(3, 'Ce qui est retiré d’un agenda, et ce qui ne l’est jamais', self::items([
                self::t('Deux tâches au même moment donnent deux rendez-vous : rien n’est retiré pour cause de chevauchement.'),
                self::t('Un rendez-vous n’est retiré que si sa tâche est supprimée, n’a plus de dates, ou passe à un autre technicien.'),
                self::t('Retirer un technicien d’une liste n’efface rien dans son agenda.'),
                self::t('Outlook et Google Agenda : un rendez-vous ne se supprime que là où il a été créé ; supprimé de l’autre côté, il y revient.'),
            ]));
    }

    // ---------------------------------------------------------------------
    //  Invitation par e-mail
    // ---------------------------------------------------------------------

    private static function invite(): string
    {
        return self::section(1, 'Le principe', self::items([
            self::t('GLPI n’accède à %s : il envoie au technicien, par sa propre messagerie, une invitation de calendrier standard.', self::strong('aucun agenda')),
            self::t('Aucune application, aucun droit à donner chez Microsoft ou Google.'),
            self::t('Fonctionne avec Outlook, Google Agenda et la plupart des agendas.'),
        ]))
            . self::section(2, 'Ce que reçoit le technicien', self::items([
                self::t('Un mail d’invitation avec l’objet, les dates, la description et, si le plugin RP est actif, le lien de signature.'),
                self::t('Outlook inscrit l’invitation à l’agenda dès sa réception, en « provisoire ». Google Agenda le fait selon le réglage « Ajouter les invitations à mon agenda » du technicien.'),
                self::t('Tâche modifiée : la %s est renvoyée, l’agenda met à jour le rendez-vous sans en créer un second.', self::strong('même invitation')),
                self::t('Tâche supprimée, déplanifiée ou passée à un autre technicien : une annulation est envoyée.'),
            ]))
            . self::section(3, 'Ce qu’il faut dans GLPI', self::items([
                self::t('Configuration → Notifications : les notifications par courriel doivent être activées, et la messagerie d’envoi configurée.'),
                self::t('Une adresse d’expédition. L’adresse « sans réponse » est utilisée si elle existe : aucune réponse n’est demandée au technicien, pour qu’un « Accepté » ne revienne pas dans GLPI sous forme de ticket.'),
                self::t('Une adresse mail sur la fiche GLPI du technicien.'),
            ]))
            . self::section(4, 'Les limites', self::items([
                self::t('GLPI ne sait pas si l’invitation a été reçue, acceptée ou classée en indésirable.'),
                self::t('Le sens « Agenda → GLPI » est impossible : rien n’est lu dans l’agenda.'),
                self::t('Si le technicien supprime le rendez-vous de son agenda, il n’est renvoyé qu’à la prochaine modification de la tâche.'),
            ]))
            . self::section(5, 'Vérifier', self::items([
                self::t('« Vérifier la messagerie de GLPI » indique l’adresse d’expédition utilisée.'),
                self::t('Dans le suivi, « Envoyer une invitation de test » envoie au technicien une invitation d’un quart d’heure pour le lendemain, à refuser ou supprimer.'),
            ]))
            . self::section(6, 'Problèmes courants', self::errors('glpisync-help-invite-errors', [
                'mail' => [
                    self::t('L’envoi de mails est désactivé, ou aucune adresse d’expédition'),
                    self::t('Activez les notifications par courriel et renseignez l’adresse d’expédition dans Configuration → Notifications.'),
                ],
                'smtp' => [
                    self::t('« Invitation non envoyée »'),
                    self::t('Le serveur de messagerie de GLPI a refusé ou n’a pas répondu. L’invitation reste en attente et repart seule ; vérifiez la configuration de la messagerie si cela dure.'),
                ],
                'display' => [
                    self::t('Le mail arrive, mais sans boutons d’invitation ou sans inscription à l’agenda'),
                    self::t('Vérifiez qu’il n’est pas en indésirable. Dans Google Agenda : Paramètres → Paramètres des événements → « Ajouter les invitations à mon agenda ». Dans Outlook, le traitement automatique des demandes de réunion doit être actif (réglage par défaut).'),
                ],
            ]));
    }

    // ---------------------------------------------------------------------
    //  Microsoft : parties communes aux deux applications
    // ---------------------------------------------------------------------

    private static function microsoftChoice(): string
    {
        return self::section(1, 'Choisir l’application', self::items([
            self::t(
                '%s : séparée du SSO, son secret n’a aucun effet sur la connexion des utilisateurs.',
                self::strong('Application dédiée (recommandé)')
            ),
            self::t(
                '%s : aucune saisie dans GLPI, mais si son secret expire, la connexion SSO ET l’agenda tombent ensemble.',
                self::strong('Reprendre l’application d’OAuthSSO')
            ),
        ]));
    }

    /**
     * @param string $extra fragment HTML ajouté sous les étapes
     */
    private static function microsoftPermission(string $extra = ''): string
    {
        return self::section(3, 'Ajouter la permission', self::items([
            self::t(
                'API autorisées → Ajouter une autorisation → Microsoft Graph → %s (pas « déléguées »).',
                self::strong('Autorisations d’application')
            ),
            self::t('Cocher %s → Ajouter des autorisations.', self::code('Calendars.ReadWrite')),
            self::t(
                'Cliquer « Accorder un consentement d’administrateur pour <votre organisation> » : le statut doit passer à une coche verte.'
            ),
            self::t('Rôle requis pour ce consentement : Administrateur général ou Administrateur de rôle privilégié.'),
        ]) . $extra);
    }

    private static function microsoftAccounts(): string
    {
        return self::section(6, 'Correspondance des comptes', self::items([
            self::t(
                'L’adresse mail principale du technicien dans GLPI — ou, à défaut, son identifiant GLPI — doit être identique à son identifiant de connexion Microsoft (UPN) : Entra → Utilisateurs → « Nom d’utilisateur principal ».'
            ),
            self::t('Le plugin essaie l’adresse mail, puis l’identifiant, et retient celle des deux qui répond.'),
            self::t('La boîte doit avoir une licence Exchange Online.'),
        ]));
    }

    private static function microsoftScope(): string
    {
        return self::section(7, 'Limiter l’accès aux techniciens (conseillé)', self::items([
            self::t(
                'Par défaut, l’application accède aux calendriers de %s de l’organisation.',
                self::strong('toutes les boîtes')
            ),
            self::t(
                'Un groupe Exchange permet de la limiter aux seuls techniciens : %s.',
                self::tabLink(self::TAB_SCOPE, 'voir l’onglet « Outlook : limiter l’accès »')
            ),
        ]));
    }

    private static function microsoftErrors(string $id): string
    {
        return self::section(8, 'Erreurs courantes', self::errors($id, [
            'aadsts7000222' => [
                self::t('%s — secret expiré', self::code('AADSTS7000222')),
                self::t(
                    'Le secret client a expiré, ou GLPI utilise l’application d’OAuthSSO au lieu de l’application dédiée. Vérifiez l’ID client indiqué dans le message du test, puis créez un nouveau secret et enregistrez sa valeur.'
                ),
            ],
            'aadsts7000215' => [
                self::t('%s — secret invalide', self::code('AADSTS7000215')),
                self::t(
                    'L’ID du secret a été collé à la place de sa valeur, ou la valeur est incomplète. Créez un nouveau secret et copiez la colonne « Valeur ».'
                ),
            ],
            'aadsts700016' => [
                self::t('%s ou %s — application ou locataire introuvable', self::code('AADSTS700016'), self::code('AADSTS90002')),
                self::t('L’ID client est incorrect, ou le Tenant ID n’est pas celui de l’organisation où l’application est inscrite.'),
            ],
            'denied' => [
                self::t('403 — accès refusé (%s, %s)', self::code('ErrorAccessDenied'), self::code('Authorization_RequestDenied')),
                self::t(
                    'La permission a été ajoutée mais le consentement administrateur n’a pas été accordé, ou elle est de type « déléguée » au lieu d’« application ». Si l’accès est limité à un groupe, le technicien n’en est peut-être pas membre : %s.',
                    self::tabLink(self::TAB_SCOPE, 'voir l’onglet « Outlook : limiter l’accès »')
                ),
            ],
            'mailbox' => [
                self::t('404 — boîte introuvable (%s, %s)', self::code('ErrorInvalidUser'), self::code('MailboxNotEnabledForRESTAPI')),
                self::t(
                    'Ni l’adresse mail GLPI du technicien ni son identifiant ne correspondent à son identifiant de connexion Microsoft (UPN), ou l’utilisateur n’a pas de licence Exchange Online.'
                ),
            ],
        ]));
    }

    // ---------------------------------------------------------------------
    //  Microsoft : application dédiée
    // ---------------------------------------------------------------------

    private static function microsoftOwn(): string
    {
        $fields = "<div class='table-responsive'><table class='table table-sm table-vcenter'><thead><tr>"
            . '<th>' . htmlescape(__('Champ dans GLPI', self::DOMAIN)) . '</th>'
            . '<th>' . htmlescape(__('Où le trouver dans Entra', self::DOMAIN)) . '</th>'
            . '<th>' . htmlescape(__('Format', self::DOMAIN)) . '</th></tr></thead><tbody>';
        foreach (
            [
                ['Identifiant de l’application (Client ID)', 'Vue d’ensemble → « ID d’application (client) »', 'GUID'],
                ['Identifiant du locataire (Tenant ID)', 'Vue d’ensemble → « ID de l’annuaire (locataire) »', 'GUID'],
                ['Secret client', 'Certificats & secrets → colonne « Valeur »', 'Chaîne d’environ 40 caractères'],
            ] as [$field, $where, $format]
        ) {
            $fields .= '<tr><td>' . htmlescape(__($field, self::DOMAIN)) . '</td><td>'
                . htmlescape(__($where, self::DOMAIN)) . '</td><td>' . htmlescape(__($format, self::DOMAIN)) . '</td></tr>';
        }
        $fields .= '</tbody></table></div>';

        return self::microsoftChoice()
            . self::section(2, 'Créer l’application dans Entra (entra.microsoft.com)', self::items([
                self::t(
                    'Applications → Inscriptions d’applications → Nouvelle inscription (menu « Identité » ou « Entra ID » selon la version du portail).'
                ),
                self::t('Nom libre (par exemple « GLPI Calendrier »), type de compte « Locataire unique », URI de redirection : laisser vide.'),
            ]))
            . self::microsoftPermission()
            . self::section(4, 'Créer le secret', self::items([
                self::t('Certificats & secrets → Nouveau secret client.'),
                self::t(
                    'Copier la colonne %s (environ 40 caractères), pas l’« ID du secret » (format GUID). La valeur n’est plus visible ensuite.',
                    self::strong('Valeur')
                ),
                self::t('Noter la date d’expiration : à l’expiration, la synchronisation s’arrête jusqu’à la saisie d’un nouveau secret.'),
            ]))
            . self::section(5, 'Champs à remplir dans GLPI', $fields)
            . self::microsoftAccounts()
            . self::microsoftScope()
            . self::microsoftErrors('glpisync-help-ms-own-errors');
    }

    // ---------------------------------------------------------------------
    //  Microsoft : application d'OAuthSSO
    // ---------------------------------------------------------------------

    /**
     * @param array<int,array{name:string,client_id:string,tenant_id:string}> $apps
     */
    private static function microsoftOauthsso(array $apps): string
    {
        if (count($apps) === 0) {
            $found = "<div class='alert alert-info mb-0'>" . self::t(
                'Aucune application Microsoft active dans OAuthSSO pour l’instant : cette possibilité n’apparaît dans la liste « Application Entra » que si le plugin OAuthSSO est actif avec une application Microsoft / Azure active.'
            ) . '</div>';
        } else {
            $rows = '';
            foreach ($apps as $app) {
                $tenant = $app['tenant_id'] !== '' ? $app['tenant_id'] : __('vide', self::DOMAIN);
                $rows .= '<tr><td>' . htmlescape($app['name']) . '</td><td>' . self::code($app['client_id'])
                    . '</td><td>' . self::code($tenant) . '</td></tr>';
            }
            $found = self::items([
                self::t('Applications → Inscriptions d’applications → onglet « Toutes les applications ».'),
                self::t('Cherchez l’application par son « ID d’application (client) » : c’est l’ID client de l’application d’OAuthSSO, rappelé ci-dessous.'),
            ])
                . "<div class='table-responsive mt-2'><table class='table table-sm table-vcenter mb-0'><thead><tr>"
                . '<th>' . htmlescape(__('Application d’OAuthSSO', self::DOMAIN)) . '</th>'
                . '<th>' . htmlescape(__('ID client à chercher dans Entra', self::DOMAIN)) . '</th>'
                . '<th>' . htmlescape(__('Tenant ID', self::DOMAIN)) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
        }

        return self::microsoftChoice()
            . self::section(2, 'Retrouver l’application d’OAuthSSO dans Entra (entra.microsoft.com)', $found)
            . self::microsoftPermission(
                "<p class='mt-2 mb-0 text-secondary'>" . self::t(
                    'Les autorisations déjà présentes sur l’application (connexion des utilisateurs : %s, %s, %s…) restent en place : on en AJOUTE une, on n’en retire aucune.',
                    self::code('openid'),
                    self::code('profile'),
                    self::code('User.Read')
                ) . '</p>'
            )
            . self::section(4, 'Secret : rien à créer', self::items([
                self::t('GLPI reprend le secret déjà enregistré dans OAuthSSO.'),
                self::t(
                    'Quand ce secret expire, renouvelez-le dans Entra puis dans OAuthSSO : la connexion SSO et l’agenda repartent ensemble.'
                ),
            ]))
            . self::section(5, 'Dans GLPI', self::items([
                self::t('Dans « Application Entra », choisissez « Celle d’OAuthSSO : … » puis enregistrez. Aucun autre champ à remplir.'),
                self::t(
                    'Dans OAuthSSO, le champ « Tenant ID » de l’application doit contenir l’identifiant de VOTRE organisation (GUID de « ID de l’annuaire (locataire) »), pas %s.',
                    self::code('common')
                ),
            ]))
            . self::microsoftAccounts()
            . self::microsoftScope()
            . self::microsoftErrors('glpisync-help-ms-oauthsso-errors');
    }

    // ---------------------------------------------------------------------
    //  Microsoft : limiter l'application à un groupe de techniciens
    // ---------------------------------------------------------------------

    /**
     * @param string $client_id ID client de l'application Entra utilisée par GLPI, ou ''
     */
    private static function microsoftScopeGuide(string $client_id): string
    {
        $app = $client_id !== '' ? $client_id : __('<ID d’application>', self::DOMAIN);
        $object = __('<ID d’objet>', self::DOMAIN);
        $group = 'GLPI-Agenda';
        $group_mail = 'glpi-agenda@votredomaine.fr';
        $scope = 'GLPI Agenda';
        $technician = 'technicien@votredomaine.fr';
        $role = 'Application Calendars.ReadWrite';

        $choice = self::table(
            ['', 'Rôle Exchange (recommandé)', 'Règle d’accès d’application'],
            [
                [self::t('Nom chez Microsoft'), self::t('RBAC for Applications'), self::t('Application Access Policy')],
                [
                    self::t('Statut'),
                    self::t('Méthode actuelle.'),
                    self::t('Ancienne méthode : Microsoft l’a remplacée par le rôle Exchange. Elle fonctionne encore.'),
                ],
                [
                    self::t('Permission %s dans Entra', self::code('Calendars.ReadWrite')),
                    self::t('%s, une fois le rôle en place.', self::strong('À retirer')),
                    self::t('%s, avec son consentement.', self::strong('À garder')),
                ],
                [
                    self::t('« Tester la connexion » dans GLPI'),
                    self::t('Signale la permission absente : c’est normal.'),
                    self::t('Vert.'),
                ],
                [self::t('Mise en place'), self::t('Paragraphe 5.'), self::t('Paragraphe 6.')],
            ]
        ) . "<p class='mt-2 mb-0'>" . self::t(
            '%s N’utilisez qu’une des deux façons pour une même application : cumulées, leurs autorisations s’additionnent.',
            self::strong('Attention.')
        ) . '</p>';

        $role_steps = self::steps([
            self::t(
                '%s Entra → Applications d’entreprise → ouvrir l’application → Vue d’ensemble : notez « ID d’application » et « ID d’objet ». L’« ID d’objet » de la page « Inscriptions d’applications » est différent : ne le prenez pas.',
                self::strong('Relever les deux identifiants.')
            ),
            self::t('%s', self::strong('Déclarer l’application dans Exchange.'))
                . self::command('New-ServicePrincipal -AppId "' . $app . '" -ObjectId "' . $object . '" -DisplayName "GLPI Calendrier"'),
            self::t(
                '%s Il désigne les membres du groupe ; remplacez %s par le nom de votre groupe.',
                self::strong('Créer le périmètre.'),
                self::code($group)
            )
                . self::command(
                    '$dn = (Get-Group -Identity "' . $group . '").DistinguishedName',
                    'New-ManagementScope -Name "' . $scope . '" -RecipientRestrictionFilter "MemberOfGroup -eq \'$dn\'"'
                ),
            self::t('%s', self::strong('Donner le rôle à l’application, sur ce périmètre.'))
                . self::command(
                    'New-ManagementRoleAssignment -App "' . $object . '" -Role "' . $role . '" -CustomResourceScope "' . $scope . '"'
                ),
            self::t(
                '%s La colonne %s doit indiquer %s pour un technicien du groupe et %s pour une autre boîte. Ce test répond tout de suite.',
                self::strong('Vérifier côté Exchange.'),
                self::code('InScope'),
                self::code('True'),
                self::code('False')
            )
                . self::command(
                    'Test-ServicePrincipalAuthorization -Identity "' . $object . '" -Resource "' . $technician . '" | Format-Table'
                ),
            self::t(
                '%s Entra → Inscriptions d’applications → l’application → API autorisées → ligne %s → « … » → « Révoquer le consentement d’administrateur », puis « Supprimer l’autorisation ». Tant qu’elle reste, elle s’ajoute au rôle Exchange et l’application garde l’accès à toutes les boîtes. Ne retirez que celle-là : les autres servent à la connexion des utilisateurs.',
                self::strong('En dernier, retirer la permission dans Entra.'),
                self::code('Calendars.ReadWrite')
            ),
        ]);

        $policy = self::items([
            self::t('La permission %s reste dans Entra, avec son consentement.', self::code('Calendars.ReadWrite')),
            self::t(
                'Une seule commande ; %s est l’adresse du groupe.',
                self::code($group_mail)
            )
                . self::command(
                    'New-ApplicationAccessPolicy -AppId "' . $app . '" -PolicyScopeGroupId "' . $group_mail
                    . '" -AccessRight RestrictAccess -Description "GLPI : agendas des techniciens"'
                ),
            self::t(
                'Vérifier : %s doit indiquer %s (« Accordé ») pour un technicien du groupe et %s (« Refusé ») pour une autre boîte.',
                self::code('AccessCheckResult'),
                self::code('Granted'),
                self::code('Denied')
            )
                . self::command('Test-ApplicationAccessPolicy -Identity "' . $technician . '" -AppId "' . $app . '"'),
            self::t('À réserver à une organisation qui utilise déjà ces règles : pour une nouvelle mise en place, préférez le rôle Exchange.'),
        ]);

        return self::section(1, 'À quoi ça sert', self::items([
            self::t(
                'Par défaut, la permission %s donne à l’application l’accès aux calendriers de %s de l’organisation.',
                self::code('Calendars.ReadWrite'),
                self::strong('toutes les boîtes')
            ),
            self::t('GLPI ne s’en sert que pour les techniciens de sa liste. Mais si le secret de l’application fuyait, il ouvrirait tous les calendriers : la limite se pose donc chez Microsoft.'),
            self::t('Une fois la limite en place, l’application n’atteint plus que les membres d’un groupe.'),
            self::t('Elle se règle dans %s, en PowerShell : ni dans Entra, ni dans GLPI.', self::strong('Exchange Online')),
        ]))
            . self::section(2, 'Deux façons de faire', $choice)
            . self::section(3, 'Créer le groupe des techniciens', self::items([
                self::t('Centre d’administration Exchange (admin.exchange.microsoft.com) → Destinataires → Groupes → onglet « Sécurité à extension de messagerie » → Ajouter un groupe.'),
                self::t('Nom, par exemple %s ; adresse, par exemple %s.', self::code($group), self::code($group_mail)),
                self::t(
                    'Ajoutez les techniciens comme %s : les membres d’un sous-groupe ne sont pas pris en compte.',
                    self::strong('membres directs')
                ),
                self::t('Types acceptés : groupe de sécurité à extension de messagerie, groupe Microsoft 365, liste de distribution. Un groupe de sécurité simple créé dans Entra, sans adresse, ne convient pas : Exchange ne le voit pas.'),
                self::t('Mettez-y les mêmes personnes que dans la liste des techniciens du bloc Outlook de GLPI.'),
            ]))
            . self::section(4, 'Ouvrir PowerShell pour Exchange Online', self::items([
                self::t('Compte à utiliser : un administrateur Exchange, membre du groupe de rôles « Organization Management ».'),
                self::t('Installer le module, une seule fois par poste :')
                    . self::command('Install-Module ExchangeOnlineManagement -Scope CurrentUser'),
                self::t('Se connecter :')
                    . self::command('Connect-ExchangeOnline -UserPrincipalName admin@votredomaine.fr'),
                self::t('Les commandes des paragraphes suivants se tapent dans cette fenêtre.'),
            ]))
            . self::section(5, 'Façon recommandée : le rôle Exchange', $role_steps)
            . self::section(6, 'Autre façon : la règle d’accès d’application', $policy)
            . self::section(7, 'Vérifier dans GLPI', self::items([
                self::t(
                    'Attendez : un changement met de %s à s’appliquer aux appels de GLPI. Les commandes de test d’Exchange, elles, répondent tout de suite.',
                    self::strong('30 minutes à 2 heures')
                ),
                self::t('Dans « 3. Suivi », cliquez « Tester l’accès » sur un technicien du groupe : la réponse doit être « Accès au calendrier Outlook … : OK ».'),
                self::t('Avec le rôle Exchange, « Tester la connexion » signale que la permission est absente : c’est normal, et c’est la preuve qu’elle est bien retirée d’Entra. Seul « Tester l’accès » compte.'),
                self::t('Technicien dans la liste de GLPI mais hors du groupe : « accès refusé » dans le suivi. Ses tâches restent en attente et repartent seules une fois qu’il est dans le groupe.'),
            ]))
            . self::section(8, 'Au quotidien', self::items([
                self::t('Nouveau technicien : ajoutez-le au groupe Exchange ET à la liste des techniciens du bloc Outlook.'),
                self::t('Départ d’un technicien : retirez-le des deux. Rien n’est effacé dans son agenda.'),
                self::t('Voir ce qui est en place :')
                    . self::command(
                        'Get-ManagementRoleAssignment -Role "' . $role . '"',
                        'Get-ManagementScope',
                        'Get-ApplicationAccessPolicy'
                    ),
            ]))
            . self::section(9, 'Problèmes courants', self::errors('glpisync-help-scope-errors', [
                'wait' => [
                    self::t('« Accès refusé » pour un technicien pourtant dans le groupe'),
                    self::t(
                        'Le changement n’est pas encore appliqué : comptez jusqu’à 2 heures. Vérifiez aussi qu’il est membre direct du groupe (pas par un sous-groupe), puis relancez la commande de test d’Exchange avec son adresse.'
                    ),
                ],
                'open' => [
                    self::t('L’application atteint encore des boîtes hors du groupe'),
                    self::t(
                        'Avec le rôle Exchange : la permission %s est encore accordée dans Entra et s’ajoute au rôle. Révoquez son consentement et supprimez-la ; « Tester la connexion » doit ensuite signaler qu’elle est absente.',
                        self::code('Calendars.ReadWrite')
                    ),
                ],
                'testconn' => [
                    self::t('« Tester la connexion » indique que la permission manque'),
                    self::t('C’est normal avec le rôle Exchange : Entra ne connaît pas les droits donnés dans Exchange. Utilisez « Tester l’accès » sur un technicien.'),
                ],
                'objectid' => [
                    self::t('%s refuse l’identifiant', self::code('New-ServicePrincipal')),
                    self::t('L’« ID d’objet » vient de la page « Inscriptions d’applications ». Prenez celui de la page « Applications d’entreprise ».'),
                ],
                'group' => [
                    self::t('Le groupe est introuvable ou refusé'),
                    self::t('C’est un groupe de sécurité simple, sans adresse, créé dans Entra : Exchange ne le voit pas. Créez un groupe de sécurité à extension de messagerie.'),
                ],
                'rights' => [
                    self::t('Une commande est refusée faute de droits'),
                    self::t('Le compte connecté à PowerShell doit être membre du groupe de rôles « Organization Management » d’Exchange Online.'),
                ],
            ]));
    }

    // ---------------------------------------------------------------------
    //  Google
    // ---------------------------------------------------------------------

    private static function google(string $client_id): string
    {
        $scope = PluginGlpisyncCalendarGoogleClient::SCOPE;

        return self::section(1, 'Ce qu’il faut', self::items([
            self::t('Des comptes %s : un compte Gmail personnel ne peut pas être utilisé.', self::strong('Google Workspace')),
            self::t('Un accès à Google Cloud (console.cloud.google.com) pour créer un compte de service.'),
            self::t('Un super-administrateur Google Workspace (admin.google.com) pour autoriser ce compte de service sur le domaine.'),
        ]))
            . self::section(2, 'Activer l’API dans Google Cloud', self::items([
                self::t('Créez ou choisissez un projet.'),
                self::t('API et services → Bibliothèque → « Google Calendar API » → Activer.'),
            ]))
            . self::section(3, 'Créer le compte de service', self::items([
                self::t('IAM et administration → Comptes de service → Créer un compte de service.'),
                self::t('Nom libre (par exemple « GLPI Agenda »). Aucun rôle à lui attribuer dans le projet : passez les étapes facultatives.'),
            ]))
            . self::section(4, 'Créer la clé JSON', self::items([
                self::t('Ouvrez le compte de service → onglet « Clés » → Ajouter une clé → Créer une clé → JSON. Un fichier est téléchargé : conservez-le en lieu sûr.'),
                self::t(
                    'Si la création est refusée : dans une organisation Google Cloud créée depuis mai 2024, elle est bloquée par défaut. Un administrateur des règles d’organisation doit lever la contrainte %s pour le projet.',
                    self::code('iam.disableServiceAccountKeyCreation')
                ),
            ]))
            . self::section(5, 'Autoriser le compte de service sur le domaine', self::items([
                self::t('Dans admin.google.com : Sécurité → Contrôle des accès et des données → Commandes des API → Gérer la délégation au niveau du domaine → Ajouter.'),
                $client_id !== ''
                    ? self::t('« ID client » : %s (celui du compte de service enregistré dans GLPI).', self::code($client_id))
                    : self::t(
                        '« ID client » : le NUMÉRO du compte de service (champ %s du fichier JSON), pas son adresse. GLPI l’affiche une fois la clé enregistrée.',
                        self::code('client_id')
                    ),
                self::t('« Niveaux d’accès OAuth » : %s', self::code($scope)),
                self::t('Cliquer « Autoriser ». La prise d’effet est souvent immédiate, mais peut demander jusqu’à 24 heures.'),
            ]))
            . self::section(6, 'Dans GLPI', self::items([
                self::t('Collez le contenu entier du fichier JSON dans « Clé du compte de service », puis enregistrez. La clé est chiffrée et n’est jamais réaffichée.'),
                self::t('« Tester la connexion » vérifie la clé ; « Tester l’accès » sur un technicien vérifie l’autorisation sur le domaine.'),
            ]))
            . self::section(7, 'Correspondance des comptes', self::items([
                self::t('L’adresse mail principale du technicien dans GLPI — ou, à défaut, son identifiant GLPI — doit être l’adresse principale de son compte Google Workspace.'),
            ]))
            . self::section(8, 'Limiter l’accès : ce que Google permet', self::items([
                self::t(
                    'Contrairement à Microsoft, l’autorisation sur le domaine ne peut pas être limitée à un groupe : elle vaut pour %s du domaine.',
                    self::strong('tous les comptes')
                ),
                self::t(
                    'Ce qui la limite, c’est le niveau d’accès : avec %s, le compte de service ne peut toucher qu’aux événements d’agenda — ni aux mails, ni aux fichiers. N’en ajoutez aucun autre.',
                    self::code($scope)
                ),
                self::t('GLPI ne s’en sert que pour les techniciens de la liste du bloc Google Agenda.'),
                self::t('Protégez le fichier JSON : il vaut accès aux agendas. En cas de doute, supprimez la clé dans Google Cloud (compte de service → onglet « Clés ») et créez-en une nouvelle.'),
                self::t('Pour couper tout accès d’un coup : supprimez l’entrée dans « Gérer la délégation au niveau du domaine ».'),
                self::t(
                    'Si c’est trop large pour votre organisation : %s, elle n’accède à aucun agenda.',
                    self::tabLink(self::TAB_INVITE, 'utilisez l’invitation par e-mail')
                ),
            ]))
            . self::section(9, 'Erreurs courantes', self::errors('glpisync-help-google-errors', [
                'delegation' => [
                    self::t('%s — délégation refusée', self::code('unauthorized_client')),
                    self::t(
                        'Le compte de service n’est pas autorisé sur le domaine, ou pas pour la bonne portée. Dans la console d’administration, l’entrée doit porter le numéro d’ID client (pas l’adresse du compte de service) et la portée %s exactement. Après une modification, attendez quelques minutes — jusqu’à 24 heures.',
                        self::code($scope)
                    ),
                ],
                'policy' => [
                    self::t('%s ou %s — bloqué par une règle', self::code('access_denied'), self::code('admin_policy_enforced')),
                    self::t('Une règle d’administration Google Workspace bloque cette portée ou cette application : un super-administrateur doit l’autoriser (Sécurité → Commandes des API).'),
                ],
                'account' => [
                    self::t('%s « Invalid email or User ID » — compte introuvable', self::code('invalid_grant')),
                    self::t('L’adresse du technicien n’est pas celle d’un compte Google Workspace de ce domaine : corrigez son adresse mail dans GLPI.'),
                ],
                'key' => [
                    self::t('%s « Invalid JWT Signature » — clé refusée', self::code('invalid_grant')),
                    self::t('La clé a été supprimée ou désactivée dans Google Cloud, ou le fichier JSON a été collé incomplet. Créez une nouvelle clé et collez le fichier entier.'),
                ],
                'clock' => [
                    self::t('%s « Token must be a short-lived token » — horloge', self::code('invalid_grant')),
                    self::t('L’heure du serveur GLPI est décalée : synchronisez-la (NTP).'),
                ],
                'api' => [
                    self::t('403 — API non activée ou accès refusé (%s)', self::code('accessNotConfigured')),
                    self::t('L’API Google Calendar n’est pas activée dans le projet du compte de service (étape 2), ou l’agenda du technicien n’est pas accessible.'),
                ],
            ]));
    }

    // ======================================================================
    //  Comportement de la fenêtre : onglets, recherche, copie
    // ======================================================================

    private static function renderScript(): void
    {
        echo <<<'GLPISYNC_DOC_SCRIPT'
<script>
(function () {
   // La fenêtre qui vient d'être affichée ; celle d'un affichage précédent est retirée.
   var doc = document.querySelector('#glpisync-doc:not([data-glpisync-doc-ready])');
   if (!doc) {
      return;
   }
   document.querySelectorAll('#glpisync-doc[data-glpisync-doc-ready]').forEach(function (old) {
      old.parentNode.removeChild(old);
   });
   doc.setAttribute('data-glpisync-doc-ready', '1');
   // Placée directement dans la page : elle passe ainsi au-dessus de tout le reste.
   document.body.appendChild(doc);

   var texts = {};
   try {
      texts = JSON.parse(doc.getAttribute('data-glpisync-doc-texts') || '{}');
   } catch (error) {
      texts = {};
   }

   var body = doc.querySelector('.modal-body');
   var search = doc.querySelector('[data-glpisync-doc-search]');
   var status = doc.querySelector('[data-glpisync-doc-status]');
   var panes = Array.prototype.slice.call(doc.querySelectorAll('[data-glpisync-doc-pane]'));
   var wanted = '';
   var opening = false;
   var timer = null;

   function tabButton(key) {
      return doc.querySelector('[data-glpisync-doc-tab="' + key + '"]');
   }

   function activate(key) {
      var button = tabButton(key);
      if (button && !button.classList.contains('active')) {
         button.click();
      }
   }

   function activeKey() {
      var pane = doc.querySelector('[data-glpisync-doc-pane].active');
      return pane ? pane.getAttribute('data-glpisync-doc-pane') : '';
   }

   function toTop() {
      if (body) {
         body.scrollTop = 0;
      }
   }

   // Déplie ou replie une erreur courante, sans dépendre de l'état des autres.
   function setOpen(item, open) {
      var pane = item.querySelector('.accordion-collapse');
      var toggle = item.querySelector('.accordion-button');
      if (!pane || !toggle) {
         return;
      }
      pane.classList.toggle('show', open);
      toggle.classList.toggle('collapsed', !open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
   }

   // ------------------------------------------------------------------
   //  Recherche
   // ------------------------------------------------------------------

   // Texte comparable : sans accents, en minuscules, apostrophes et espaces
   // unifiés. Même longueur que l'original, pour pouvoir surligner.
   function fold(text) {
      var out = '';
      for (var i = 0; i < text.length; i++) {
         var c = text.charAt(i);
         var f;
         if (c === '’' || c === '‘') {
            f = "'";
         } else if (c === ' ' || c === ' ') {
            f = ' ';
         } else if (c > '\u007f') {
            f = c.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
         } else {
            f = c.toLowerCase();
         }
         out += f.length === 1 ? f : c;
      }
      return out;
   }

   function folded(element) {
      if (typeof element.glpisyncText !== 'string') {
         element.glpisyncText = fold(element.textContent);
      }
      return element.glpisyncText;
   }

   function hasAll(text, words) {
      for (var i = 0; i < words.length; i++) {
         if (text.indexOf(words[i]) === -1) {
            return false;
         }
      }
      return true;
   }

   function clearMarks() {
      doc.querySelectorAll('mark[data-glpisync-doc-mark]').forEach(function (mark) {
         var parent = mark.parentNode;
         parent.replaceChild(document.createTextNode(mark.textContent), mark);
         parent.normalize();
      });
   }

   function mark(element, words) {
      var walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, null);
      var nodes = [];
      while (walker.nextNode()) {
         nodes.push(walker.currentNode);
      }
      nodes.forEach(function (node) {
         var text = node.nodeValue;
         var plain = fold(text);
         var ranges = [];
         words.forEach(function (word) {
            var from = 0;
            var at = plain.indexOf(word, from);
            while (at !== -1) {
               ranges.push([at, at + word.length]);
               from = at + word.length;
               at = plain.indexOf(word, from);
            }
         });
         if (ranges.length === 0) {
            return;
         }
         ranges.sort(function (a, b) { return a[0] - b[0]; });

         var fragment = document.createDocumentFragment();
         var position = 0;
         ranges.forEach(function (range) {
            var start = Math.max(range[0], position);
            if (range[1] <= start) {
               return;
            }
            if (start > position) {
               fragment.appendChild(document.createTextNode(text.slice(position, start)));
            }
            var found = document.createElement('mark');
            found.setAttribute('data-glpisync-doc-mark', '');
            found.textContent = text.slice(start, range[1]);
            fragment.appendChild(found);
            position = range[1];
         });
         if (position < text.length) {
            fragment.appendChild(document.createTextNode(text.slice(position)));
         }
         node.parentNode.replaceChild(fragment, node);
      });
   }

   function apply() {
      var words = search ? fold(search.value).split(/\s+/).filter(Boolean) : [];
      var searching = words.length > 0;
      var total = 0;
      var tabsFound = 0;
      var first = '';
      var counts = {};

      clearMarks();
      doc.querySelectorAll('[data-glpisync-doc-forced]').forEach(function (item) {
         item.removeAttribute('data-glpisync-doc-forced');
         setOpen(item, false);
      });

      panes.forEach(function (pane) {
         var key = pane.getAttribute('data-glpisync-doc-pane');
         var found = 0;

         pane.querySelectorAll('[data-glpisync-doc-section]').forEach(function (section) {
            var items = Array.prototype.slice.call(section.querySelectorAll('.accordion-item'));
            var visible = true;

            if (!searching) {
               items.forEach(function (item) { item.classList.remove('d-none'); });
            } else if (items.length > 0) {
               // Erreurs courantes : chaque erreur est un résultat à part.
               var heading = section.querySelector('h4');
               var whole = heading ? hasAll(folded(heading), words) : false;
               var shown = 0;
               items.forEach(function (item) {
                  var match = hasAll(folded(item), words);
                  item.classList.toggle('d-none', !(match || whole));
                  if (match || whole) {
                     shown++;
                  }
                  if (match) {
                     item.setAttribute('data-glpisync-doc-forced', '1');
                     setOpen(item, true);
                  }
               });
               visible = shown > 0;
               found += shown;
            } else {
               visible = hasAll(folded(section), words);
               found += visible ? 1 : 0;
            }

            section.classList.toggle('d-none', !visible);
            if (searching && visible) {
               mark(section, words);
            }
         });

         counts[key] = found;
         if (found > 0) {
            total += found;
            tabsFound++;
            first = first || key;
         }

         // Sur l'onglet : le nombre de résultats ; un onglet sans résultat est estompé.
         var button = tabButton(key);
         var badge = button ? button.querySelector('[data-glpisync-doc-badge]') : null;
         if (badge) {
            badge.textContent = String(found);
            badge.classList.toggle('d-none', !(searching && found > 0));
            button.classList.toggle('opacity-50', searching && found === 0);
         }
         var empty = pane.querySelector('[data-glpisync-doc-empty]');
         if (empty) {
            empty.classList.toggle('d-none', !(searching && found === 0));
         }
      });

      if (status) {
         status.textContent = !searching ? (texts.hint || '') : (total === 0
            ? (texts.none || '')
            : (texts.found || '%1 / %2').replace('%1', String(total)).replace('%2', String(tabsFound)));
      }

      // L'onglet affiché n'a rien : on passe au premier qui a un résultat.
      if (searching && total > 0 && !counts[activeKey()]) {
         activate(first);
      }
      toTop();
   }

   if (search) {
      search.addEventListener('input', function () {
         window.clearTimeout(timer);
         timer = window.setTimeout(apply, 150);
      });
      search.addEventListener('keydown', function (event) {
         if (event.key === 'Enter') {
            event.preventDefault();
            window.clearTimeout(timer);
            apply();
         }
      });
   }

   // ------------------------------------------------------------------
   //  Clics dans la fenêtre : lien vers un onglet, copie, effacement
   // ------------------------------------------------------------------

   function copied(button, ok) {
      var icon = button.querySelector('i');
      if (!ok || !icon) {
         return;
      }
      icon.className = 'ti ti-check';
      button.setAttribute('title', texts.copied || '');
      window.setTimeout(function () {
         icon.className = 'ti ti-copy';
         button.setAttribute('title', texts.copy || '');
      }, 1500);
   }

   function selectText(element) {
      var range = document.createRange();
      range.selectNodeContents(element);
      var selection = window.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
   }

   doc.addEventListener('click', function (event) {
      var link = event.target.closest('[data-glpisync-doc-goto]');
      if (link) {
         event.preventDefault();
         activate(link.getAttribute('data-glpisync-doc-goto'));
         toTop();
         return;
      }

      var copy = event.target.closest('[data-glpisync-doc-copy]');
      if (copy) {
         var code = copy.parentNode.querySelector('code');
         if (!code) {
            return;
         }
         if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code.textContent).then(function () {
               copied(copy, true);
            }, function () {
               selectText(code);
            });
         } else {
            // Pas de presse-papiers : la commande est sélectionnée, Ctrl+C suffit.
            selectText(code);
         }
         return;
      }

      if (event.target.closest('[data-glpisync-doc-clear]') && search) {
         search.value = '';
         window.clearTimeout(timer);
         apply();
         search.focus();
      }
   });

   // ------------------------------------------------------------------
   //  Ouverture : choix de l'onglet, puis du paragraphe
   // ------------------------------------------------------------------

   doc.addEventListener('show.bs.modal', function (event) {
      var trigger = event.relatedTarget;
      var open = trigger && trigger.getAttribute ? (trigger.getAttribute('data-glpisync-doc-open') || '') : '';
      wanted = trigger && trigger.getAttribute ? (trigger.getAttribute('data-glpisync-help-open') || '') : '';
      opening = true;

      if (search && search.value !== '') {
         search.value = '';
         window.clearTimeout(timer);
         apply();
      }

      // Outlook : l'onglet de l'application réellement choisie dans la page.
      if (open === 'microsoft') {
         var select = document.getElementById('glpisync-source');
         open = select && select.value.indexOf('oauthsso:') === 0 ? 'oauthsso' : 'own';
      }
      activate(tabButton(open) ? open : 'start');
   });

   doc.addEventListener('shown.bs.modal', function () {
      opening = false;

      if (wanted === '' || wanted === 'start') {
         toTop();
         if (search && wanted === '') {
            try {
               search.focus({ preventScroll: true });
            } catch (error) {
               search.focus();
            }
         }
         return;
      }

      // Venant d'un test en échec : on déplie l'erreur concernée. Venant du
      // bouton d'un réglage : on se place sur son paragraphe.
      var pane = doc.querySelector('[data-glpisync-doc-pane].active') || doc;
      var target = pane.querySelector('[data-glpisync-help-item="' + wanted + '"]')
         || pane.querySelector('[data-glpisync-help-item="errors"]');
      if (!target) {
         return;
      }
      if (target.classList.contains('accordion-item')) {
         setOpen(target, true);
         target.scrollIntoView({ block: 'center' });
      } else {
         target.scrollIntoView({ block: 'start' });
      }
   });

   doc.addEventListener('shown.bs.tab', function () {
      if (!opening) {
         toTop();
      }
   });
})();
</script>
GLPISYNC_DOC_SCRIPT;
    }

    // ======================================================================
    //  Erreur renvoyée par un test -> paragraphe d'aide
    // ======================================================================

    /**
     * Entrée de l'aide à ouvrir pour cette erreur, ou null si l'aide n'a rien
     * à en dire (service en panne).
     */
    public static function itemForError(string $provider, PluginGlpisyncCalendarApiException $e): ?string
    {
        $kind = $e->getKind();
        $message = $e->getMessage();

        // Connexion pas encore renseignée dans GLPI (aucun appel n'est parti) :
        // l'aide se lit depuis le début.
        $not_configured = $kind === PluginGlpisyncCalendarApiException::CONFIG && (int) $e->getCode() === 0;

        if ($provider === PluginGlpisyncCalendarConstants::PROVIDER_INVITE) {
            if ($kind === PluginGlpisyncCalendarApiException::UNREACHABLE) {
                return 'smtp';
            }

            return $not_configured ? 'mail' : self::ITEM_ERRORS;
        }

        // Service en panne : l'aide n'a rien à en dire.
        if ($kind === PluginGlpisyncCalendarApiException::UNREACHABLE) {
            return null;
        }

        if ($provider === PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE) {
            if ($kind === PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND) {
                return 'account';
            }
            if (stripos($message, 'short-lived') !== false) {
                return 'clock';
            }
            if (stripos($message, 'Invalid JWT Signature') !== false || stripos($message, 'Clé privée') !== false) {
                return 'key';
            }
            if ($kind === PluginGlpisyncCalendarApiException::DENIED) {
                return stripos($message, 'délégation') !== false ? 'delegation' : 'api';
            }

            return $not_configured ? self::ITEM_START : self::ITEM_ERRORS;
        }

        if (preg_match('/AADSTS(\d+)/', $message, $matches) === 1) {
            return match ($matches[1]) {
                '7000222'          => 'aadsts7000222',
                '7000215'          => 'aadsts7000215',
                '700016', '90002'  => 'aadsts700016',
                default            => self::ITEM_ERRORS,
            };
        }
        if ($kind === PluginGlpisyncCalendarApiException::DENIED) {
            return 'denied';
        }
        if ($kind === PluginGlpisyncCalendarApiException::MAILBOX_NOT_FOUND) {
            return 'mailbox';
        }

        return $not_configured ? self::ITEM_START : self::ITEM_ERRORS;
    }
}
