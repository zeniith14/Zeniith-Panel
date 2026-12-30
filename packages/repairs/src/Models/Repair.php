<?php

namespace Modules\Repairs\Models;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Repair extends Model
{
    public const STATUSES = ['draft' => 'Da preventivare', 'confirmed' => 'Accettata', 'in_progress' => 'In riparazione', 'done' => 'Riparata', 'cancelled' => 'Annullata'];

    /** Passaggi ammessi: una riparazione chiusa non si riapre, perché i ricambi sono già usciti dal magazzino. */
    public const TRANSITIONS = ['draft' => ['confirmed', 'cancelled'], 'confirmed' => ['in_progress', 'cancelled'], 'in_progress' => ['done', 'cancelled'], 'done' => [], 'cancelled' => []];

    protected $fillable = ['number', 'customer_id', 'technician_id', 'device', 'serial', 'problem', 'work_done', 'status', 'under_warranty', 'invoice_id', 'completed_at'];

    protected function casts(): array
    {
        return ['under_warranty' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function parts(): HasMany
    {
        return $this->hasMany(RepairPart::class);
    }

    public function isOpen(): bool
    {
        return self::TRANSITIONS[$this->status] !== [];
    }
}
