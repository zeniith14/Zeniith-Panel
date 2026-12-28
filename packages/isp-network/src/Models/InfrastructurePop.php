<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\InfrastructurePopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * POP: la sede fisica della rete (indirizzo, coordinate) che ospita rack e apparati.
 */
class InfrastructurePop extends Model
{
    /** @use HasFactory<InfrastructurePopFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return InfrastructurePopFactory::new();
    }

    public const STATUSES = ['active', 'maintenance', 'planned', 'retired'];

    protected $table = 'infra_pops';

    protected $fillable = ['name', 'slug', 'address', 'city', 'province', 'country', 'latitude', 'longitude', 'status', 'notes', 'created_by', 'updated_by'];

    public function racks(): HasMany
    {
        return $this->hasMany(InfrastructureRack::class, 'infra_pop_id');
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(InfrastructureNode::class, 'infra_pop_id');
    }

    public function networkAccessServers(): HasMany
    {
        return $this->hasMany(NetworkAccessServer::class, 'infra_pop_id');
    }

    public function outgoingUplinks(): HasMany
    {
        return $this->hasMany(InfrastructureUplink::class, 'source_pop_id');
    }

    public function incomingUplinks(): HasMany
    {
        return $this->hasMany(InfrastructureUplink::class, 'target_pop_id');
    }
}
