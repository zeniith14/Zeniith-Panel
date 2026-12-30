<?php

namespace Modules\Calendar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Gli orari sono "da orologio": salvati come sono stati scritti. */
class Event extends Model
{
    protected $table = 'calendar_events';

    protected $fillable = ['owner_id', 'title', 'starts_at', 'ends_at', 'location', 'notes', 'is_private'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_private' => 'boolean', 'owner_id' => 'integer'];
    }

    public function guests(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'calendar_event_user', 'event_id', 'user_id');
    }
}
