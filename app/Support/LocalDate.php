<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * "Oggi" per il calendario di chi usa il pannello (app.display_timezone).
 * Il server lavora in UTC: fra la mezzanotte e le 2 italiane today() darebbe
 * il giorno prima. Il risultato è una data a mezzanotte nel fuso dell'app,
 * come le colonne "date", quindi si confronta direttamente con quelle.
 */
class LocalDate
{
    /**
     * L'ora che segna l'orologio di chi usa il pannello, da confrontare con gli
     * orari digitati a mano (pianificazione degli ordini di lavoro), salvati
     * cosi' come sono stati scritti.
     */
    public static function wallClock(): Carbon
    {
        return Carbon::parse(now()->toDisplayTimezone()->format('Y-m-d H:i:s'));
    }

    public static function today(): Carbon
    {
        return Carbon::parse(now()->toDisplayTimezone()->toDateString());
    }
}
