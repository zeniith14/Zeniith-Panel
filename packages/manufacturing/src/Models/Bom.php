<?php

namespace Modules\Manufacturing\Models;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bom extends Model
{
    protected $table = 'manufacturing_boms';

    protected $fillable = ['catalog_item_id', 'quantity', 'operations', 'is_active'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'is_active' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BomLine::class);
    }

    /** @return list<string> Lavorazioni, una per riga. */
    public function steps(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->operations))));
    }
}
