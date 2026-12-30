<?php

namespace Modules\Hr\Support;

use Illuminate\Support\Carbon;

/**
 * Giorni lavorativi fra due date: lunedì-venerdì, escluse le festività nazionali
 * italiane. Il patrono cambia da comune a comune: lì si scrive la quantità a mano.
 */
final class WorkingDays
{
    public static function between(Carbon $from, Carbon $to): int
    {
        $count = 0;
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            if (! $day->isWeekend() && ! self::isHoliday($day)) {
                $count++;
            }
        }

        return $count;
    }

    public static function isHoliday(Carbon $day): bool
    {
        $fixed = ['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'];

        // San Francesco: festa nazionale dal 2026 (legge 151/2025).
        if ($day->year >= 2026) {
            $fixed[] = '10-04';
        }

        return in_array($day->format('m-d'), $fixed, true)
            || $day->isSameDay(self::easter($day->year)->addDay());
    }

    /** Algoritmo di Meeus per la Pasqua gregoriana (senza l'estensione calendar). */
    private static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}
