<?php

namespace Modules\Livechat\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $table = 'livechat_messages';

    protected $fillable = ['chat_id', 'user_id', 'body'];
}
