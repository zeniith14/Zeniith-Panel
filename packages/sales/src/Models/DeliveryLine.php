<?php

namespace Modules\Sales\Models;

use App\Models\DocumentLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryLine extends Model
{
    public $timestamps = false;

    protected $table = 'sales_delivery_lines';

    protected $fillable = ['document_line_id', 'quantity'];

    public function documentLine(): BelongsTo
    {
        return $this->belongsTo(DocumentLine::class);
    }
}
