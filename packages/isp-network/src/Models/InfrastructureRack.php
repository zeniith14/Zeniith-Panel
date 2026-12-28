<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\InfrastructureRackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfrastructureRack extends Model
{
    /** @use HasFactory<InfrastructureRackFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return InfrastructureRackFactory::new();
    }

    protected $table = 'infra_racks';

    protected $fillable = ['infra_pop_id', 'name', 'code', 'location_label', 'rack_units', 'status', 'notes', 'created_by', 'updated_by'];

    public function pop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'infra_pop_id');
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(InfrastructureNode::class, 'infra_rack_id');
    }
}
