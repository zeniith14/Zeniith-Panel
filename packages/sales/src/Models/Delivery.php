<?php

namespace Modules\Sales\Models;

use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Merce o servizi consegnati per un ordine, anche solo in parte. */
class Delivery extends Model
{
    protected $table = 'sales_deliveries';

    protected $fillable = ['number', 'document_id', 'delivered_on', 'notes', 'created_by_id'];

    protected function casts(): array
    {
        return ['delivered_on' => 'date'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryLine::class, 'sales_delivery_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
