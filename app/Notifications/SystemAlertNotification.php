<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Un unico alert generico salvato nel gestionale (canale 'database' di
 * Laravel): report macchina critico/warning, problemi Zabbix rilevati
 * dal bot Audit, macchina bloccata/andata offline. Un solo tipo di
 * notifica parametrizzato invece di una classe per caso, dato che il
 * contenuto (livello + titolo + messaggio + link) è sempre lo stesso.
 */
class SystemAlertNotification extends Notification
{
    /**
     * @param  'critical'|'warning'|'info'  $level
     */
    public function __construct(
        public string $level,
        public string $title,
        public string $message,
        public ?string $url = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'level' => $this->level,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
