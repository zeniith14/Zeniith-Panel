<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\IpAddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IpAddress extends Model
{
    /** @use HasFactory<IpAddressFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return IpAddressFactory::new();
    }

    protected $fillable = ['ip_subnet_id', 'address', 'type', 'status'];

    public function subnet(): BelongsTo
    {
        return $this->belongsTo(IpSubnet::class, 'ip_subnet_id');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(IpAssignment::class)->where('status', '!=', 'released');
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(IpAssignment::class);
    }
}
