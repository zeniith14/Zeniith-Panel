<?php

namespace App\Contracts;

/**
 * Chi raccoglie i contatti arrivati da fuori (es. il modulo del sito). Il core
 * non ne ha uno: lo registra il CRM, e chi lo usa controlla con bound().
 */
interface LeadIntake
{
    public function capture(string $name, string $email, ?string $phone, ?string $company, string $source, string $message): void;
}
