<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Gruppo e listino di un cliente. */
class CustomerSalesSetting extends Model
{
    protected $fillable = ['customer_id', 'customer_group_id', 'price_list_id'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }
}
