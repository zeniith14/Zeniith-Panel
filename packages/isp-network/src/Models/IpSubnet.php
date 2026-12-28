<?php

namespace Modules\IspNetwork\Models;

use Modules\IspNetwork\Support\Network\Cidr;
use Database\Factories\IpSubnetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IpSubnet extends Model
{
    /** @use HasFactory<IpSubnetFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return IpSubnetFactory::new();
    }

    public const OPERATIONAL = 'operational';

    public const CUSTOMER = 'customer';

    protected $fillable = [
        'ip_block_id', 'subnet_kind', 'parent_subnet_id', 'network_kit_id', 'network_access_server_id',
        'cidr', 'gateway', 'vlan_id', 'description', 'announcer', 'status',
    ];

    public function block(): BelongsTo
    {
        return $this->belongsTo(IpBlock::class, 'ip_block_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_subnet_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_subnet_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(IpAssignment::class);
    }

    public function scopeOperational($query)
    {
        return $query->where('subnet_kind', self::OPERATIONAL);
    }

    public function scopeCustomer($query)
    {
        return $query->where('subnet_kind', self::CUSTOMER);
    }

    public function cidrInfo(): Cidr
    {
        return Cidr::parse($this->cidr);
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(NetworkKit::class, 'network_kit_id');
    }

    public function networkAccessServer(): BelongsTo
    {
        return $this->belongsTo(NetworkAccessServer::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(IpAddress::class);
    }
}
