<?php

namespace Modules\Manufacturing\Models;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Production extends Model
{
    public const STATUSES = ['draft' => 'Bozza', 'confirmed' => 'Confermato', 'done' => 'Prodotto', 'cancelled' => 'Annullato'];

    protected $table = 'manufacturing_orders';

    protected $fillable = ['number', 'bom_id', 'catalog_item_id', 'quantity', 'status', 'planned_on', 'completed_at'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'planned_on' => 'date', 'completed_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ProductionLine::class, 'production_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ProductionStep::class, 'production_id')->orderBy('id');
    }
}
