<?php

return [
    // Fuso orario con cui si decide in che anno o mese cade un numero: con
    // l'ora UTC del server un documento della notte di Capodanno finirebbe
    // nell'anno sbagliato.
    'timezone' => env('SEQUENCES_TIMEZONE', env('APP_DISPLAY_TIMEZONE', 'Europe/Rome')),
];
