<?php

include('../../../inc/includes.php');

Session::checkLoginUser();
if (!PluginGlpisyncCalendarConfig::canAdmin()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

// Le jeton CSRF du formulaire est vérifié par GLPI avant d'arriver ici.
if (isset($_POST['update'])) {
    $errors = PluginGlpisyncCalendarConfig::saveConfiguration($_POST);
    foreach ($errors as $error) {
        Session::addMessageAfterRedirect(htmlescape($error), true, ERROR);
    }
    if (count($errors) === 0) {
        Session::addMessageAfterRedirect('Configuration enregistrée.', true, INFO);
    }
}

Html::redirect(PluginGlpisyncCalendarConfig::getConfigTabUrl());
