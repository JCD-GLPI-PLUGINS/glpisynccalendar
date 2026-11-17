<?php

/**
 * Actions de la page de configuration (administrateurs seulement), en JSON :
 *  - test_connection : le fournisseur accepte-t-il l'application ?
 *  - test_access     : l'application atteint-elle l'agenda d'un technicien ? Pour un
 *                      technicien prévenu par invitation : envoi d'une invitation de test.
 *  - force_sync      : remettre en file les tâches à venir d'un technicien.
 *
 * GLPI a contrôlé l'origine de la requête (Sec-Fetch-Site, Origin) avant
 * d'arriver ici : les appels de la page sont des POST de la même origine.
 */

Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');

/**
 * @param array<string,mixed> $extra champs ajoutés à la réponse (`help` : aide à ouvrir)
 */
$respond = static function (bool $ok, string $message, int $status = 200, array $extra = []): void {
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
};

// Agenda visé par le test en cours : sert à choisir l'aide en cas d'échec, et à
// rappeler l'application Microsoft utilisée dans le message.
$tested_provider = null;
$with_application = static function (string $message) use (&$tested_provider): string {
    if ($tested_provider !== PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT) {
        return $message;
    }
    $application = PluginGlpisyncCalendarConfig::describeMicrosoftApplication();

    return $application !== '' ? $message . ' ' . $application : $message;
};

if (!PluginGlpisyncCalendarConfig::canAdmin()) {
    $respond(false, 'Accès refusé.', 403);
    return;
}

$action = trim((string) ($_POST['action'] ?? ''));
$user_id = (int) ($_POST['user_id'] ?? 0);

try {
    switch ($action) {
        case 'test_connection':
            $provider = (string) ($_POST['provider'] ?? '');
            if (
                !in_array($provider, [
                    PluginGlpisyncCalendarConstants::PROVIDER_GOOGLE,
                    PluginGlpisyncCalendarConstants::PROVIDER_INVITE,
                ], true)
            ) {
                $provider = PluginGlpisyncCalendarConstants::PROVIDER_MICROSOFT;
            }
            $tested_provider = $provider;
            $respond(true, $with_application(PluginGlpisyncCalendarConfig::getClient($provider)->testConnection()));
            return;

        case 'test_access':
            $provider = PluginGlpisyncCalendarUserState::getProvider($user_id);
            if ($provider === null) {
                $respond(false, 'Ce technicien n’est pas dans la liste des techniciens synchronisés.');
                return;
            }

            // Essaie son adresse mail, puis son identifiant GLPI, et retient celle qui répond.
            $tested_provider = $provider;
            $client = PluginGlpisyncCalendarConfig::getClient($provider);
            [, $message] = PluginGlpisyncCalendarUserState::tryMailboxes(
                $user_id,
                static fn (string $address): string => $client->testAccess($address)
            );
            $respond(true, $with_application($message));
            return;

        case 'force_sync':
            if (!PluginGlpisyncCalendarUserState::isSynchronized($user_id)) {
                $respond(false, 'Ce technicien n’est pas dans la liste des techniciens synchronisés.');
                return;
            }

            $queued = (new PluginGlpisyncCalendarQueueRepository())->enqueueUpcomingForUser($user_id);
            $respond(true, sprintf(
                '%d tâche(s) à venir remise(s) en file : elles partent au prochain passage de l’action automatique.',
                $queued
            ));
            return;

        default:
            $respond(false, 'Action inconnue.', 400);
            return;
    }
} catch (PluginGlpisyncCalendarApiException $e) {
    // Refus du fournisseur ou connexion incomplète : le message dit quoi faire,
    // et un lien ouvre l'aide sur le paragraphe qui explique cette erreur.
    $extra = [];
    if ($tested_provider !== null) {
        $item = PluginGlpisyncCalendarHelp::itemForError($tested_provider, $e);
        if ($item !== null) {
            $extra['help'] = ['provider' => $tested_provider, 'item' => $item];
        }
    }
    $respond(false, $with_application($e->getMessage()), 200, $extra);
} catch (Throwable $e) {
    $respond(false, $e->getMessage(), 500);
}
