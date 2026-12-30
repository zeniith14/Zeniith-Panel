<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Singola rata/scadenza di pagamento associata a una fattura.
 */
class InvoiceInstallment extends Model
{
    protected $fillable = [
        'invoice_id',
        'position',
        'due_date',
        'amount',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'due_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
