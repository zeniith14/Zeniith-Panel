<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class OrderInvoiceLine extends Model
{
    public $timestamps = false;

    protected $table = 'sales_order_invoice_lines';

    protected $fillable = ['document_line_id', 'quantity'];
}
