<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

$files = [
    'Constants.php',
    'Http.php',
    'EventData.php',
    'EventMap.php',
    'CalendarClient.php',
    'GraphClient.php',
    'GoogleClient.php',
    'InviteClient.php',
    'Logger.php',
    'UserState.php',
    'Config.php',
    'Help.php',
    'QueueRepository.php',
    'SyncService.php',
    'PullService.php',
    'QueueProcessor.php',
    'HookHandler.php',
];

foreach ($files as $file) {
    require_once __DIR__ . '/' . $file;
}
