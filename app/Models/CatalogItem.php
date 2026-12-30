<?php

namespace App\Models;

use App\Enums\CatalogItemType;
use App\Models\Concerns\HasDocumentSequence;
use App\Models\Concerns\HasExternalIdentifiers;
use Database\Factories\CatalogItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    /** @use HasFactory<CatalogItemFactory> */
    use HasDocumentSequence, HasExternalIdentifiers, HasFactory;

    protected $fillable = ['sku', 'barcode', 'type', 'name', 'description', 'unit', 'base_price', 'tax_rate_id', 'is_active'];

    protected function casts(): array
    {
        return ['type' => CatalogItemType::class, 'base_price' => 'decimal:8', 'is_active' => 'boolean'];
    }

    protected function sequenceKey(): string
    {
        return 'catalog_item';
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function documentLines(): HasMany
    {
        return $this->hasMany(DocumentLine::class);
    }
}
