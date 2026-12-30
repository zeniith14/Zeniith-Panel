<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fattura preparata da un ordine, con le quantità che copre. */
class OrderInvoice extends Model
{
    protected $table = 'sales_order_invoices';

    protected $fillable = ['document_id', 'invoice_id', 'deposit', 'deposit_percent', 'deducted'];

    protected function casts(): array
    {
        return ['deposit' => 'array', 'deducted' => 'array', 'deposit_percent' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderInvoiceLine::class, 'sales_order_invoice_id');
    }
}
