<?php

namespace Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Casella IMAP da cui nascono i ticket di un team. */
class Mailbox extends Model
{
    public const ENCRYPTIONS = ['ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS', 'none' => 'Nessuna'];

    protected $table = 'helpdesk_mailboxes';

    protected $fillable = [
        'team_id', 'address', 'host', 'port', 'encryption', 'username', 'password', 'is_active',
        'uid_validity', 'last_uid', 'checked_at', 'last_error',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'is_active' => 'boolean', 'checked_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
