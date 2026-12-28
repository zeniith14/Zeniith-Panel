<?php

namespace Modules\IspNetwork\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetworkBrasManagementIp extends Model
{
    protected $fillable = ['network_access_server_id', 'label', 'management_ip', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function networkAccessServer(): BelongsTo
    {
        return $this->belongsTo(NetworkAccessServer::class);
    }
}
