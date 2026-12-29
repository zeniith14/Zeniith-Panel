<?php

return [
    /*
     * Registro delle telefonate nelle Comunicazioni. Va indicata la sede del
     * centralino della propria azienda: quelli configurati sulle altre sedi
     * sono dei clienti e le loro chiamate non vanno registrate.
     */
    'call_log' => [
        'site_id' => env('UCM_CALL_LOG_SITE'),
        // Il centralino scrive gli orari nel suo fuso.
        'timezone' => env('UCM_CALL_LOG_TIMEZONE', 'Europe/Rome'),
    ],
];
