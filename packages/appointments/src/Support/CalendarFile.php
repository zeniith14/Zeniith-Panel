<?php

namespace Modules\Appointments\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Appointments\Models\Appointment;

/** Il file .ics che aggiunge (o toglie) l'appuntamento dal calendario di chi lo riceve. */
final class CalendarFile
{
    public static function of(Appointment $appointment): string
    {
        // Nel database ci sono orari "da orologio" del fuso di visualizzazione: il file li vuole in UTC.
        $utc = fn (CarbonInterface $time): string => Carbon::parse($time->format('Y-m-d H:i:s'), config('app.display_timezone'))->utc()->format('Ymd\THis\Z');
        $text = fn (string $value): string => str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', ''], $value);
        $cancelled = $appointment->status === 'cancelled';
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        return implode("\r\n", array_filter([
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Panel//Appuntamenti//IT',
            'METHOD:'.($cancelled ? 'CANCEL' : 'PUBLISH'),
            'BEGIN:VEVENT',
            "UID:appointment-{$appointment->id}@{$host}",
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'SEQUENCE:'.($appointment->updated_at?->timestamp ?? 0),
            'DTSTART:'.$utc($appointment->starts_at),
            'DTEND:'.$utc($appointment->ends_at),
            'SUMMARY:'.$text($appointment->type->name),
            $appointment->type->location ? 'LOCATION:'.$text($appointment->type->location) : null,
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT',
            'END:VCALENDAR',
        ]))."\r\n";
    }
}
