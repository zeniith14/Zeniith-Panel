<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\NetworkAccessServerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BRAS / NAS: apparato di accesso (MikroTik) con credenziali API cifrate.
 */
class NetworkAccessServer extends Model
{
    /** @use HasFactory<NetworkAccessServerFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return NetworkAccessServerFactory::new();
    }

    public const DEVICE_TYPES = ['mikrotik', 'cisco', 'juniper', 'huawei', 'other'];

    protected $fillable = [
        'infra_pop_id', 'freeradius_server_id', 'code', 'name', 'vendor', 'model', 'device_type', 'hostname',
        'management_ip', 'api_port', 'api_username', 'api_password', 'api_ssl', 'status', 'notes',
    ];

    protected $hidden = ['api_password'];

    protected function casts(): array
    {
        return ['api_password' => 'encrypted', 'api_ssl' => 'boolean'];
    }

    public function managementIps(): HasMany
    {
        return $this->hasMany(NetworkBrasManagementIp::class);
    }

    public function subnets(): HasMany
    {
        return $this->hasMany(IpSubnet::class);
    }

    public function pop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'infra_pop_id');
    }

    public function freeRadiusServer(): BelongsTo
    {
        return $this->belongsTo(FreeRadiusServer::class);
    }
}
