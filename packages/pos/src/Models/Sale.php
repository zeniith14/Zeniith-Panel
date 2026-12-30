<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prezzi al banco IVA compresa. Le righe restano come sono state vendute:
 * [{catalog_item_id, description, quantity, price, tax_rate}].
 */
class Sale extends Model
{
    public const PAYMENTS = ['cash' => 'Contanti', 'card' => 'Carta'];

    protected $table = 'pos_sales';

    protected $fillable = ['session_id', 'number', 'table_name', 'status', 'lines', 'total', 'tax_total', 'payment', 'received', 'user_id', 'paid_at'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total' => 'decimal:2', 'tax_total' => 'decimal:2', 'received' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }
}
