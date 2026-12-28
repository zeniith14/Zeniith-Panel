<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\NetworkKitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NetworkKit extends Model
{
    /** @use HasFactory<NetworkKitFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return NetworkKitFactory::new();
    }

    protected $fillable = ['provider', 'code', 'name', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function subnets(): HasMany
    {
        return $this->hasMany(IpSubnet::class);
    }
}
