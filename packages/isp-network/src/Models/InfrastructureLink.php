<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\InfrastructureLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link topologico tra due porte di apparati (o, in mancanza di porte, tra due nodi).
 */
class InfrastructureLink extends Model
{
    /** @use HasFactory<InfrastructureLinkFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return InfrastructureLinkFactory::new();
    }

    public const LINK_TYPES = ['ethernet', 'fiber', 'radio', 'pon', 'xgspon', 'wireless_ptp', 'wireless_ptmp', 'vlan', 'tunnel', 'wholesale', 'logical', 'other'];

    public const ACCESS_TYPES = ['gpon', 'xgspon', 'radio_fwa', 'radio_ptp', 'radio_ptmp', 'ethernet', 'ftth_active', 'fttc', 'wholesale', 'vpn', 'backhaul', 'core', 'transport', 'other'];

    public const ROLES = ['access', 'aggregation', 'core', 'backhaul', 'transport', 'customer_access', 'wholesale_handoff', 'pon_distribution', 'radio_backhaul', 'management', 'logical', 'other'];

    public const TIERS = ['access', 'distribution', 'aggregation', 'core', 'edge', 'management', 'external', 'other'];

    public const DOMAINS = ['customer', 'pop', 'metro', 'backbone', 'wholesale', 'management', 'none'];

    public const STATUSES = ['planned', 'active', 'maintenance', 'degraded', 'fault', 'disabled', 'archived'];

    protected $table = 'infra_links';

    protected $fillable = [
        'source_port_id', 'target_port_id', 'source_node_id', 'target_node_id', 'link_type', 'access_type',
        'relationship_role', 'topology_tier', 'propagation_domain', 'is_customer_edge', 'status', 'capacity',
        'medium', 'vlan', 'description', 'metadata_json',
    ];

    protected function casts(): array
    {
        return ['is_customer_edge' => 'boolean', 'metadata_json' => 'array'];
    }

    public function sourcePort(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNodePort::class, 'source_port_id');
    }

    public function targetPort(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNodePort::class, 'target_port_id');
    }

    public function sourceNode(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'source_node_id');
    }

    public function targetNode(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'target_node_id');
    }
}
