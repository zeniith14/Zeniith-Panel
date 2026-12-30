<?php

namespace Modules\Planning\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Planning\Models\Shift;

class WeekShiftsMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  Collection<int, Shift>  $shifts */
    public function __construct(public readonly User $person, public readonly Carbon $monday, public readonly Collection $shifts) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'I tuoi turni dal '.$this->monday->format('d/m/Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'planning::email');
    }
}
