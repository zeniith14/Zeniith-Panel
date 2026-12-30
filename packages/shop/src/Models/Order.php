<?php

namespace Modules\Shop\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUSES = ['new' => 'Nuovo', 'confirmed' => 'Confermato', 'shipped' => 'Spedito', 'cancelled' => 'Annullato'];

    public const PAYMENTS = ['delivery' => 'Alla consegna', 'transfer' => 'Bonifico'];

    protected $table = 'shop_orders';

    protected $fillable = ['number', 'name', 'email', 'phone', 'address', 'payment', 'lines', 'total', 'status', 'invoice_id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total' => 'decimal:2'];
    }
}
