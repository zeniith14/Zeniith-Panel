<?php

return [
    // Token bearer statico per l'endpoint /api/danea/sync, consumato dallo
    // script Python esterno di importazione anagrafiche Danea.
    'sync_token' => env('DANEA_SYNC_TOKEN'),

    // Connessione diretta a Firebird (Danea EasyFatt), alternativa allo
    // script esterno: integrazione predisposta ma non ancora attiva di
    // default, vedi docs del pacchetto.
    'firebird' => [
        'driver' => 'firebird',
        'host' => env('DANEA_DB_HOST', '127.0.0.1'),
        'database' => env('DANEA_DB_PATH', 'C:\\Programmi (x86)\\Danea EasyFatt\\Azienda.fdb'),
        'username' => env('DANEA_DB_USER', 'SYSDBA'),
        'password' => env('DANEA_DB_PASSWORD', 'masterkey'),
        'charset' => 'UTF8',
        'prefix' => '',
    ],
];
