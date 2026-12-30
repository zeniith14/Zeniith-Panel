<?php

namespace Modules\Communications\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamChannel extends Model
{
    protected $table = 'communication_team_channels';

    protected $fillable = ['name', 'slug', 'description', 'is_private', 'created_by'];

    protected function casts(): array
    {
        return ['is_private' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'communication_team_channel_members', 'channel_id', 'user_id')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TeamMessage::class, 'channel_id')->orderBy('created_at')->orderBy('id');
    }

    public function isAccessibleBy(User $user): bool
    {
        if (! $this->is_private || $user->isRoot() || $this->created_by === $user->id) {
            return true;
        }

        return $this->members()->where('users.id', $user->id)->exists();
    }
}
