<?php

namespace Modules\Helpdesk\Support;

use App\Models\Customer;
use App\Support\PublicUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;

/**
 * Pagine per il cliente, senza account: si entra con un link firmato che
 * arriva per email, quindi solo chi legge quella casella.
 */
final class Portal
{
    /** Quanto vale il link a un singolo ticket. Ogni email ne porta uno nuovo. */
    private const TICKET_DAYS = 90;

    public static function available(): bool
    {
        return Team::query()->where('portal_enabled', true)->exists();
    }

    public static function allows(Ticket $ticket): bool
    {
        return (bool) $ticket->team?->portal_enabled && filled($ticket->contact_email);
    }

    /** @return Builder<Ticket> I ticket che quell'indirizzo può vedere. */
    public static function ticketsFor(string $email): Builder
    {
        return Ticket::query()
            ->whereRaw('lower(contact_email) = ?', [mb_strtolower(trim($email))])
            ->whereHas('team', fn (Builder $team) => $team->where('portal_enabled', true));
    }

    /** Il cliente in anagrafica con quell'indirizzo, anche se non ha mai aperto richieste. */
    public static function customerFor(string $email): ?Customer
    {
        return Customer::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])
            ->where('status', '!=', 'archived')->oldest('id')->first();
    }

    /** Ha richieste da vedere, oppure è un cliente e il portale è acceso. */
    public static function canEnter(string $email): bool
    {
        return filled($email) && (self::ticketsFor($email)->exists() || (self::available() && self::customerFor($email) !== null));
    }

    public static function ticketUrl(Ticket $ticket): string
    {
        return self::signed('portal.ticket', ['ticket' => $ticket->id], self::TICKET_DAYS * 24 * 60);
    }

    /**
     * La firma non dipende dal dominio, così regge anche dietro un proxy.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function signed(string $route, array $parameters, int $minutes = 120): string
    {
        return PublicUrl::to(URL::temporarySignedRoute($route, now()->addMinutes($minutes), $parameters, absolute: false));
    }
}
