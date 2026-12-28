<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\InfrastructureNodePortFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfrastructureNodePort extends Model
{
    /** @use HasFactory<InfrastructureNodePortFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return InfrastructureNodePortFactory::new();
    }

    public const TYPES = ['ethernet', 'sfp', 'sfp_plus', 'qsfp', 'pon', 'uplink', 'management', 'virtual', 'other'];

    public const STATUSES = ['available', 'used', 'reserved', 'disabled', 'maintenance', 'fault'];

    protected $table = 'infra_node_ports';

    protected $fillable = ['infra_node_id', 'name', 'label', 'port_type', 'status', 'speed', 'vlan', 'description', 'metadata_json'];

    protected function casts(): array
    {
        return ['metadata_json' => 'array'];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'infra_node_id');
    }

    public function isOccupied(): bool
    {
        return InfrastructureLink::query()
            ->where('source_port_id', $this->id)
            ->orWhere('target_port_id', $this->id)
            ->exists();
    }
}
