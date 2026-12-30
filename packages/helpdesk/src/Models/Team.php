<?php

namespace Modules\Helpdesk\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Team extends Model
{
    public const ASSIGNMENT_METHODS = [
        'manual' => 'A mano',
        'round_robin' => 'A turno',
        'balanced' => 'A chi ha meno ticket aperti',
    ];

    protected $table = 'helpdesk_teams';

    protected $fillable = ['name', 'assignment_method', 'working_days', 'work_start', 'work_end', 'is_active', 'portal_enabled', 'auto_close_days'];

    protected function casts(): array
    {
        return ['working_days' => 'array', 'is_active' => 'boolean', 'portal_enabled' => 'boolean'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'helpdesk_team_user', 'helpdesk_team_id', 'user_id')->orderBy('name');
    }

    public function mailbox(): HasOne
    {
        return $this->hasOne(Mailbox::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
