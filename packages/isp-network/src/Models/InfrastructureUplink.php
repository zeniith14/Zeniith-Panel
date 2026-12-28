<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\InfrastructureUplinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfrastructureUplink extends Model
{
    /** @use HasFactory<InfrastructureUplinkFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return InfrastructureUplinkFactory::new();
    }

    protected $table = 'infra_uplinks';

    protected $fillable = [
        'name', 'source_node_id', 'target_node_id', 'source_pop_id', 'target_pop_id', 'medium',
        'capacity_mbps', 'provider', 'circuit_code', 'status', 'notes', 'created_by', 'updated_by',
    ];

    public function sourceNode(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'source_node_id');
    }

    public function targetNode(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'target_node_id');
    }

    public function sourcePop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'source_pop_id');
    }

    public function targetPop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'target_pop_id');
    }
}
