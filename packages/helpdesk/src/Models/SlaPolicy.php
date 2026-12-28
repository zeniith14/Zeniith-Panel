<?php

namespace Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;

/** Tempi promessi per una priorità, validi per un team o per tutti. */
class SlaPolicy extends Model
{
    protected $table = 'helpdesk_sla_policies';

    protected $fillable = ['team_id', 'priority', 'first_response_minutes', 'resolution_minutes'];

    /** La regola del team vince su quella generale. */
    public static function for(Ticket $ticket): ?self
    {
        return self::query()
            ->where('priority', $ticket->priority)
            ->where(fn ($query) => $query->whereNull('team_id')->orWhere('team_id', $ticket->team_id))
            ->get()
            ->sortByDesc(fn (self $policy): bool => $policy->team_id !== null)
            ->first();
    }
}
