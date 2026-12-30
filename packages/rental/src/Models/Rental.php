<?php

namespace Modules\Rental\Models;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rental extends Model
{
    public const STATUSES = ['reserved' => 'Prenotato', 'out' => 'Consegnato', 'returned' => 'Rientrato', 'cancelled' => 'Annullato'];

    protected $fillable = ['number', 'asset_id', 'customer_id', 'starts_on', 'ends_on', 'delivered_on', 'returned_on', 'status', 'daily_price', 'notes', 'invoice_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'delivered_on' => 'date', 'returned_on' => 'date', 'daily_price' => 'decimal:2'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Giorni da pagare: dal primo all'ultimo compresi, contando anche il ritardo nel rientro. */
    public function days(): int
    {
        $end = $this->returned_on !== null && $this->returned_on->gt($this->ends_on) ? $this->returned_on : $this->ends_on;

        return (int) $this->starts_on->diffInDays($end) + 1;
    }

    public function total(): string
    {
        return bcmul((string) $this->daily_price, (string) $this->days(), 2);
    }
}
