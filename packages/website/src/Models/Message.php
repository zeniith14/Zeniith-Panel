<?php

namespace Modules\Website\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $table = 'website_messages';

    protected $fillable = ['name', 'email', 'phone', 'company', 'message', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
