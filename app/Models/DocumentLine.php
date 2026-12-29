<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Riga di un documento. Si scrive con HasDocumentLines::saveTotals(). */
class DocumentLine extends Model
{
    protected $fillable = [
        'position', 'catalog_item_id', 'sku', 'description', 'unit', 'quantity', 'unit_price', 'discount_percent',
        'net_total', 'tax_rate_id', 'tax_rate', 'tax_natura', 'tax_esigibilita',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:8',
            'discount_percent' => 'decimal:2',
            'net_total' => 'decimal:2',
            'tax_rate' => 'decimal:2',
        ];
    }

    public function lineable(): MorphTo
    {
        return $this->morphTo();
    }
}
