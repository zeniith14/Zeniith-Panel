<?php

return [
    // Avviso "c'è una nuova versione" per l'amministratore: la versione
    // installata (file VERSION) contro l'ultima pubblicata su GitHub.
    'enabled' => (bool) env('UPDATE_CHECK', true),
    'repository' => env('UPDATE_REPOSITORY', 'zeniith14/Zeniith-Panel'),
    'version_file' => base_path('VERSION'),
    // Scritto da panel.sh / panel.ps1: il sistema della macchina.
    'host_file' => storage_path('app/panel-host.json'),
    // Scritto dal controllo quotidiano.
    'status_file' => storage_path('app/panel-update.json'),
];
