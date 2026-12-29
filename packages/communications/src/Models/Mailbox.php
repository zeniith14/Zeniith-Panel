<?php

namespace Modules\Communications\Models;

use Illuminate\Database\Eloquent\Model;

class Mailbox extends Model
{
    protected $table = 'communication_mailboxes';

    protected $fillable = ['address', 'host', 'port', 'encryption', 'username', 'password', 'is_active', 'uid_validity', 'last_uid', 'checked_at', 'last_error'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'is_active' => 'boolean', 'checked_at' => 'datetime'];
    }
}
