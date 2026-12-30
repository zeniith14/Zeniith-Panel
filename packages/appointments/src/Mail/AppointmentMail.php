<?php

namespace Modules\Appointments\Mail;

use App\Support\PublicUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Modules\Appointments\Models\Appointment;
use Modules\Appointments\Support\CalendarFile;

/**
 * Conferma, spostamento, annullamento o promemoria. Al cliente va il link per
 * spostare o annullare; alla persona incaricata i dati di chi ha prenotato.
 */
class AppointmentMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  'booked'|'moved'|'reminder'  $reason  Ignorato se l'appuntamento è annullato. */
    public function __construct(public readonly Appointment $appointment, public readonly string $reason = 'booked', public readonly bool $forStaff = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->title()}: {$this->appointment->starts_at->format('d/m/Y H:i')}");
    }

    public function content(): Content
    {
        return new Content(view: 'appointments::emails.appointment', with: [
            'title' => $this->title(),
            // La firma non dipende dal dominio, così regge anche dietro un proxy.
            'manageUrl' => ! $this->forStaff && $this->appointment->status === 'confirmed'
                ? PublicUrl::to(URL::temporarySignedRoute('booking.manage', $this->appointment->starts_at->addDay(), ['appointment' => $this->appointment->id], absolute: false))
                : null,
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => CalendarFile::of($this->appointment), 'appuntamento.ics')->withMime('text/calendar')];
    }

    private function title(): string
    {
        return match (true) {
            $this->appointment->status === 'cancelled' => 'Appuntamento annullato',
            $this->reason === 'moved' => 'Appuntamento spostato',
            $this->reason === 'reminder' => 'Promemoria per domani',
            default => $this->forStaff ? 'Nuova prenotazione' : 'Appuntamento confermato',
        };
    }
}
