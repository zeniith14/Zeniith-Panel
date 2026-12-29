<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Imponibile e imposta di un documento per ogni aliquota. */
class DocumentTaxSummary extends Model
{
    protected $fillable = ['tax_rate', 'tax_natura', 'tax_esigibilita', 'taxable_total', 'tax_total'];

    protected function casts(): array
    {
        return ['tax_rate' => 'decimal:2', 'taxable_total' => 'decimal:2', 'tax_total' => 'decimal:2'];
    }
}
