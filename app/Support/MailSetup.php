<?php

namespace App\Support;

/** Se le email escono davvero: con il mailer "log" finiscono solo nel registro. */
final class MailSetup
{
    public const NOT_READY = 'La posta non è configurata: l’email non è partita. Imposta il server di posta (MAIL_MAILER) e riprova.';

    public static function ready(): bool
    {
        return config('mail.default') !== 'log';
    }
}
