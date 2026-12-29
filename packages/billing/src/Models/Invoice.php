<?php

namespace Modules\Billing\Models;

use App\Models\Concerns\HasDocumentLines;
use App\Models\Customer;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Sales\CustomerSnapshot;
use App\Support\Sequences\SequenceGenerator;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasDocumentLines, HasFactory;

    /** Campi che non cambiano più dopo l'emissione. */
    private const LOCKED_WHEN_ISSUED = ['number', 'issued_at', 'customer_id', 'description', 'amount', 'legacy_unsplit', 'billing_snapshot'];

    protected $fillable = [
        'customer_id',
        'number',
        'issued_at',
        'description',
        'amount',
        'due_date',
        'status',
        'paid_at',
        'created_by',
        'legacy_unsplit',
        'billing_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
            'legacy_unsplit' => 'boolean',
            'billing_snapshot' => 'array',
        ];
    }

    /** Ultima barriera: vale per qualunque codice provi a cambiare una fattura emessa. */
    protected static function booted(): void
    {
        static::updating(function (self $invoice): void {
            if ($invoice->getOriginal('issued_at') !== null && $invoice->isDirty(self::LOCKED_WHEN_ISSUED)) {
                throw new LogicException('Una fattura emessa non si può modificare.');
            }
        });
        static::deleting(function (self $invoice): void {
            if (! $invoice->isDeletable()) {
                throw new LogicException('Una fattura emessa non si può eliminare: va annullata.');
            }
        });
    }

    /**
     * Assegna il numero definitivo. Numero e fattura si salvano insieme: se
     * qualcosa fallisce il numero torna libero e non resta un buco.
     */
    public function issue(): void
    {
        DB::transaction(function (): void {
            $draft = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($draft->status !== 'draft') {
                throw new LogicException('Questa fattura è già stata emessa.');
            }

            $draft->update([
                'number' => app(SequenceGenerator::class)->next('invoice'),
                'issued_at' => now(),
                'billing_snapshot' => CustomerSnapshot::of($draft->customer),
                ...$draft->payments()->exists() && bccomp($draft->paidTotal(), (string) $draft->amount, 2) >= 0
                    ? ['status' => 'paid']
                    : ['status' => 'unpaid'],
            ]);
        });

        $this->refresh();
    }

    public function linesAreLocked(): bool
    {
        return $this->issued_at !== null;
    }

    /** Solo quelle mai numerate, se non hanno pagamenti. */
    public function isDeletable(): bool
    {
        return $this->number === null && ! $this->payments()->exists();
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
        return $this->status === 'unpaid' && $this->due_date !== null && $this->due_date->isBefore(LocalDate::today());
    }

    public function displayStatus(): string
    {
        if ($this->status === 'unpaid' && $this->isOverdue()) {
            return 'overdue';
        }

        return $this->status;
    }
}
