<?php

namespace App\Contracts;

use App\Models\User;

/**
 * Ciò che un plugin ha collegato a un ticket. Si registra con il tag
 * TicketRelatedRecords::class; chi mostra il ticket li legge tutti.
 */
interface TicketRelatedRecords
{
    /** @return list<array{title: string, url: string}> Solo ciò che l'utente può vedere. */
    public function forTicket(int $ticketId, User $viewer): array;
}
