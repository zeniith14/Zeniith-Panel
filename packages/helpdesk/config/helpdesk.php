<?php

return [
    // Fuso orario in cui valgono gli orari di lavoro dei team. Il pannello
    // salva le date in UTC, ma "9:00-18:00" è un orario locale.
    'timezone' => env('HELPDESK_TIMEZONE', 'Europe/Rome'),
];
