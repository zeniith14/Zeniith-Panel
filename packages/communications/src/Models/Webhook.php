<?php

namespace Modules\Communications\Models;

use Illuminate\Database\Eloquent\Model;

class Webhook extends Model
{
    protected $table = 'communication_webhooks';

    protected $fillable = ['name', 'channel', 'slug', 'secret', 'outbound_url', 'is_active'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'is_active' => 'boolean'];
    }

    /** La firma di un corpo, come va messa e come si controlla. */
    public function sign(string $timestamp, string $body): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$body}", $this->secret);
    }
}
