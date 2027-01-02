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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasDocumentLines, HasFactory;

    public const TYPE_INVOICE = 'invoice';

    public const TYPE_CREDIT_NOTE = 'credit_note';

    public const SDI_STATUSES = [
        'not_sent' => 'Non inviata',
        'generated' => 'XML generato',
        'sent' => 'Inviata allo SDI',
        'delivered' => 'Consegnata',
        'accepted' => 'Accettata',
        'rejected' => 'Scartata',
    ];

    /** Campi che non cambiano più dopo l'emissione. */
    private const LOCKED_WHEN_ISSUED = [
        'number',
        'issued_at',
        'customer_id',
        'document_type',
        'credit_for_invoice_id',
        'description',
        'amount',
        'legacy_unsplit',
        'billing_snapshot',
    ];

    protected $fillable = [
        'customer_id',
        'document_type',
        'credit_for_invoice_id',
        'number',
        'issued_at',
        'description',
        'notes',
        'amount',
        'due_date',
        'payment_method_code',
        'status',
        'paid_at',
        'sent_at',
        'sent_to',
        'reminder_sent_at',
        'reminder_count',
        'sdi_status',
        'sdi_transmission_id',
        'sdi_generated_at',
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
            'sent_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'reminder_count' => 'integer',
            'sdi_generated_at' => 'datetime',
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

    public function isCreditNote(): bool
    {
        return $this->document_type === self::TYPE_CREDIT_NOTE;
    }

    public function documentLabel(): string
    {
        return $this->isCreditNote() ? 'Nota di credito' : 'Fattura';
    }

    /**
     * Assegna il numero definitivo. Numero e documento si salvano insieme: se
     * qualcosa fallisce il numero torna libero e non resta un buco.
     */
    public function issue(): void
    {
        DB::transaction(function (): void {
            $draft = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($draft->status !== 'draft') {
                throw new LogicException('Questo documento è già stato emesso.');
            }

            $sequenceKey = $draft->isCreditNote() ? 'credit_note' : 'invoice';
            $snapshot = self::buildSnapshot($draft->customer);

            $targetStatus = 'unpaid';
            $paidAt = null;

            if ($draft->isCreditNote()) {
                $original = $draft->credit_for_invoice_id !== null
                    ? self::query()->lockForUpdate()->find($draft->credit_for_invoice_id)
                    : null;

                $original?->assertCreditFits((string) $draft->amount);

                if ($original !== null && $original->status === 'unpaid') {
                    // La nota di credito compensa (in tutto o in parte) la fattura ancora aperta.
                    $remainingBeforeCredit = $original->balance();
                    $creditAbs = bcsub('0', (string) $draft->amount, 2);

                    if (bccomp($creditAbs, $remainingBeforeCredit, 2) <= 0) {
                        $targetStatus = 'paid';
                        $paidAt = now();
                    }
                }
            } elseif ($draft->payments()->exists() && bccomp($draft->paidTotal(), (string) $draft->amount, 2) >= 0) {
                $targetStatus = 'paid';
                $paidAt = now();
            }

            $draft->update([
                'number' => app(SequenceGenerator::class)->next($sequenceKey),
                'issued_at' => now(),
                'billing_snapshot' => $snapshot,
                'status' => $targetStatus,
                ...($paidAt !== null ? ['paid_at' => $paidAt] : []),
            ]);

            if ($draft->isCreditNote() && $draft->credit_for_invoice_id !== null) {
                $original = self::query()->lockForUpdate()->find($draft->credit_for_invoice_id);
                if ($original !== null && $original->status === 'unpaid' && bccomp($original->balance(), '0', 2) <= 0) {
                    $original->update(['status' => 'paid', 'paid_at' => now()]);
                }
            }
        });

        $this->refresh();
    }

    /**
     * Snapshot fiscale completo (inclusi i campi indirizzo strutturati per FatturaPA).
     *
     * @return array<string, mixed>
     */
    public static function buildSnapshot(Customer $customer): array
    {
        $site = $customer->legalSite() ?? $customer->operationalSite();

        return [
            ...CustomerSnapshot::of($customer),
            'street' => $site?->address,
            'postal_code' => $site?->postal_code,
            'city' => $site?->city,
            'province' => $site?->province,
            'country' => $site?->country ?: 'IT',
        ];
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

    public function creditForInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credit_for_invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'credit_for_invoice_id')->orderByDesc('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderByDesc('paid_at');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(InvoiceInstallment::class)->orderBy('position')->orderBy('due_date');
    }

    public function paidTotal(): string
    {
        return bcadd((string) $this->payments()->sum('amount'), '0', 2);
    }

    /** Totale stornato tramite note di credito emesse e non annullate (valore positivo). */
    public function creditedTotal(): string
    {
        if ($this->isCreditNote()) {
            return '0.00';
        }

        $sum = (string) $this->creditNotes()
            ->whereNotNull('issued_at')
            ->where('status', '!=', 'cancelled')
            ->sum('amount');

        // Gli importi delle note di credito sono negativi: restituiamo il valore assoluto stornato.
        return bccomp($sum, '0', 2) < 0 ? bcsub('0', $sum, 2) : bcadd($sum, '0', 2);
    }

    /**
     * Saldo residuo da incassare (positivo per fatture) o da rimborsare (negativo per note di credito aperte).
     */
    public function balance(): string
    {
        if ($this->status === 'cancelled') {
            return '0.00';
        }

        if ($this->isCreditNote()) {
            if ($this->status === 'paid') {
                return '0.00';
            }

            return bcsub((string) $this->amount, $this->paidTotal(), 2);
        }

        $credited = $this->creditedTotal();
        $balance = bcsub(bcsub((string) $this->amount, $this->paidTotal(), 2), $credited, 2);

        // Se è stata stornata dopo l'incasso, il rimborso si registra sulla nota di credito.
        return bccomp($credited, '0', 2) > 0 && bccomp($balance, '0', 2) < 0 ? '0.00' : $balance;
    }

    /** Quanto si può ancora incassare (fattura) o rimborsare (nota di credito), mai negativo. */
    public function outstanding(): string
    {
        $balance = $this->balance();
        $owed = $this->isCreditNote() ? bcsub('0', $balance, 2) : $balance;

        return bccomp($owed, '0', 2) > 0 ? $owed : '0.00';
    }

    /** Quanto della fattura si può ancora stornare. */
    public function creditableAmount(): string
    {
        $left = bcsub((string) $this->amount, $this->creditedTotal(), 2);

        return bccomp($left, '0', 2) > 0 ? $left : '0.00';
    }

    /** @throws InvalidArgumentException se la nota di credito supera quello che resta da stornare. */
    public function assertCreditFits(string $creditTotal): void
    {
        $credit = bccomp($creditTotal, '0', 2) < 0 ? bcsub('0', $creditTotal, 2) : $creditTotal;

        if (bccomp($credit, $this->creditableAmount(), 2) > 0) {
            throw new InvalidArgumentException('La nota di credito supera l’importo stornabile della fattura ('.number_format((float) $this->creditableAmount(), 2, ',', '.').' €).');
        }
    }

    /** Saldo assoluto positivo utile per moduli di pagamento/rimborso. */
    public function payableAmount(): string
    {
        $balance = $this->balance();

        return bccomp($balance, '0', 2) < 0 ? bcsub('0', $balance, 2) : $balance;
    }

    /**
     * Stato di ciascuna scadenza (rata) calcolato FIFO sugli incassi + storni.
     *
     * @return list<array{id: int|null, position: int, due_date: Carbon|null, amount: string, paid: string, remaining: string, status: string, note: string|null}>
     */
    public function installmentSchedule(): array
    {
        $rows = $this->installments;
        if ($rows->isEmpty()) {
            $balance = $this->balance();
            $remaining = bccomp($balance, '0', 2) > 0 ? $balance : '0.00';

            return [[
                'id' => null,
                'position' => 1,
                'due_date' => $this->due_date,
                'amount' => bcadd((string) $this->amount, '0', 2),
                'paid' => bcsub((string) $this->amount, $remaining, 2),
                'remaining' => $remaining,
                'status' => $this->displayStatus(),
                'note' => null,
            ]];
        }

        $available = bcadd($this->paidTotal(), $this->creditedTotal(), 2);
        $schedule = [];

        foreach ($rows as $row) {
            $rowAmount = bcadd((string) $row->amount, '0', 2);
            $allocated = bccomp($available, $rowAmount, 2) >= 0 ? $rowAmount : (bccomp($available, '0', 2) > 0 ? $available : '0.00');
            $available = bcsub($available, $allocated, 2);
            $remaining = bcsub($rowAmount, $allocated, 2);

            if (bccomp($remaining, '0', 2) <= 0) {
                $status = 'paid';
            } elseif ($this->status === 'unpaid' && $row->due_date->isBefore(LocalDate::today())) {
                $status = 'overdue';
            } else {
                $status = $this->status;
            }

            $schedule[] = [
                'id' => $row->id,
                'position' => $row->position,
                'due_date' => $row->due_date,
                'amount' => $rowAmount,
                'paid' => $allocated,
                'remaining' => $remaining,
                'status' => $status,
                'note' => $row->note,
            ];
        }

        return $schedule;
    }

    /**
     * "In ritardo" non è salvato in tabella - è unpaid + scadenza passata.
     */
    public function isOverdue(): bool
    {
        if ($this->status !== 'unpaid' || $this->isCreditNote()) {
            return false;
        }

        return $this->due_date !== null && $this->due_date->isBefore(LocalDate::today());
    }

    public function displayStatus(): string
    {
        if ($this->status === 'unpaid' && $this->isOverdue()) {
            return 'overdue';
        }

        return $this->status;
    }

    /** Ricalcola lo stato paid/unpaid dopo aggiunta o rimozione di un pagamento. */
    public function refreshPaymentStatus(): void
    {
        if (in_array($this->status, ['draft', 'cancelled'], true)) {
            return;
        }

        if ($this->isCreditNote()) {
            $settled = bccomp($this->paidTotal(), (string) $this->amount, 2) <= 0;
        } else {
            $covered = bcadd($this->paidTotal(), $this->creditedTotal(), 2);
            $settled = bccomp($covered, (string) $this->amount, 2) >= 0;
        }

        if ($settled) {
            $this->update(['status' => 'paid', 'paid_at' => $this->paid_at ?? now()]);
        } else {
            $this->update(['status' => 'unpaid', 'paid_at' => null]);
        }
    }
}
