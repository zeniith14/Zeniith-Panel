<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['draft' => 'Bozza', 'ordered' => 'Ordinato', 'cancelled' => 'Annullato'];

    protected $fillable = ['number', 'supplier_id', 'status', 'ordered_on', 'expected_on', 'notes', 'created_by_id'];

    protected function casts(): array
    {
        return ['ordered_on' => 'immutable_date', 'expected_on' => 'immutable_date'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->latest('id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** Totale IVA esclusa. */
    public function total(): string
    {
        return $this->lines->reduce(fn (string $sum, PurchaseLine $line): string => bcadd($sum, bcmul((string) $line->quantity, (string) $line->unit_price, 8), 8), '0');
    }
}
