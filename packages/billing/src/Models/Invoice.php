<?php

namespace Modules\Billing\Models;

use App\Models\Customer;
use App\Models\User;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'number',
        'description',
        'amount',
        'due_date',
        'status',
        'paid_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    protected static function newFactory(): Factory
    {
        return InvoiceFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderByDesc('paid_at');
    }

    public function paidTotal(): string
    {
        return (string) $this->payments()->sum('amount');
    }

    public function balance(): string
    {
        return bcsub((string) $this->amount, $this->paidTotal(), 2);
    }

    /**
     * "In ritardo" non è salvato in tabella - è unpaid + scadenza passata.
     * Niente job schedulato, niente colonna che può disallinearsi.
     */
    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_date !== null && $this->due_date->isPast();
    }

    public function displayStatus(): string
    {
        if ($this->status === 'unpaid' && $this->isOverdue()) {
            return 'overdue';
        }

        return $this->status;
    }
}
