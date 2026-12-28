<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\InfrastructureNodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nodo: un apparato di rete (router, switch, OLT, BRAS...) installato in un POP/rack.
 */
class InfrastructureNode extends Model
{
    /** @use HasFactory<InfrastructureNodeFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return InfrastructureNodeFactory::new();
    }

    public const TYPES = ['bras', 'olt', 'nas', 'router', 'switch', 'aggregation', 'core', 'pop', 'other'];

    protected $table = 'infra_nodes';

    protected $fillable = [
        'name', 'slug', 'node_type', 'infra_pop_id', 'infra_rack_id', 'vendor', 'model',
        'management_ip', 'loopback_ip', 'location', 'status', 'metadata_json', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['metadata_json' => 'array'];
    }

    public function pop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'infra_pop_id');
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(InfrastructureRack::class, 'infra_rack_id');
    }

    public function ports(): HasMany
    {
        return $this->hasMany(InfrastructureNodePort::class, 'infra_node_id');
    }
}
