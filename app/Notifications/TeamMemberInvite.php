<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamMemberInvite extends Notification
{
    use Queueable;

    public function __construct(private readonly string $plainTextToken) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Sei stato invitato su Zeniith Panel')
            ->greeting('Ciao'.($notifiable->name ? ' '.$notifiable->name : '').',')
            ->line('Sei stato aggiunto al gestionale Zeniith Panel. Per attivare il tuo account scegli una password cliccando sul pulsante qui sotto.')
            ->action('Imposta la password', route('invite.accept', ['token' => $this->plainTextToken]))
            ->line('Il link è valido 7 giorni.')
            ->line('Se non ti aspettavi questo invito, ignora questa email.');
    }
}
