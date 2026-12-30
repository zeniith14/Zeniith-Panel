<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Qualcuno chiede di comprare qualcosa; chi approva ne fa un ordine. */
class PurchaseRequest extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'In attesa', 'approved' => 'Approvata', 'rejected' => 'Rifiutata'];

    protected $fillable = ['catalog_item_id', 'description', 'quantity', 'reason', 'status', 'decision_note', 'purchase_order_id', 'requested_by_id', 'decided_by_id'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }
}
