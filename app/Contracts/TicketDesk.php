<?php

namespace App\Contracts;

use App\Models\User;
use App\Support\NewTicket;

/**
 * Il servizio di assistenza visto dal core. Lo registra il plugin di
 * ticketing: se nessun plugin è attivo l'interfaccia non è legata a nulla e
 * chi la usa deve prevederlo (dipendenza facoltativa, default null).
 */
interface TicketDesk
{
    /**
     * Apre un ticket. I warning segnalano ciò che non è stato riconosciuto
     * (es. la tipologia) senza impedire l'apertura.
     *
     * @return array{ticket_id: int, ticket_number: string, warnings: list<string>}
     */
    public function open(NewTicket $ticket): array;

    /**
     * Contatori per il menu.
     *
     * @return array{open: int, mine: int, unassigned: int, late: int}
     */
    public function counts(User $user): array;
}
