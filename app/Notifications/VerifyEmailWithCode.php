<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class VerifyEmailWithCode extends Notification
{
    use Queueable;

    public function __construct(private readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Conferma il tuo account - Zeniith Panel')
            ->greeting('Ciao'.($notifiable->name ? ' '.$notifiable->name : '').',')
            ->line('Usa questo codice per attivare il tuo account sul gestionale Zeniith:')
            ->line(new HtmlString(
                '<div style="text-align:center; margin: 24px 0;">'.
                '<span style="display:inline-block; font-size:32px; font-weight:700; letter-spacing:8px; '.
                'background:#f6f7fb; color:#171a2b; padding:16px 24px; border-radius:12px;">'.
                e($this->code).
                '</span></div>'
            ))
            ->line('Il codice scade tra 15 minuti.')
            ->line('Se non hai richiesto tu la registrazione, ignora questa email.');
    }
}
