<?php

return [

    /*
    |--------------------------------------------------------------------------
    | FreeRADIUS
    |--------------------------------------------------------------------------
    |
    | Integrazione esclusivamente in lettura.
    | Il gestionale legge le sessioni dalla tabella radacct.
    |
    */

    'enabled' => env('FREERADIUS_ENABLED', false),

    'connection' => 'freeradius',

    /*
    | Fuso orario in cui FreeRADIUS scrive le date in radacct (sono senza
    | fuso: il server RADIUS usa la sua ora locale, mentre il gestionale
    | lavora in UTC). Serve per calcolare "da quanti minuti" senza sbagliare
    | di due ore.
    */
    'timezone' => env('FREERADIUS_TIMEZONE', 'Europe/Rome'),

    /*
    | Una sessione ancora "aperta" ma senza aggiornamenti da più di questi
    | minuti è di solito un residuo (riavvio del NAS senza chiusura): non fa
    | fede per dire che la linea è collegata.
    */
    'stale_after_minutes' => (int) env('FREERADIUS_STALE_AFTER_MINUTES', 120),

];
