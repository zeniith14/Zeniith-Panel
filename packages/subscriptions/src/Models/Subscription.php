<?php

namespace Modules\Subscriptions\Models;

use App\Models\Concerns\HasDocumentLines;
use App\Models\Customer;
use App\Models\CustomerSite;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasDocumentLines, HasFactory;

    /** @var array<string, array{0: string, 1: int}> Etichetta e durata in mesi. */
    public const PERIODS = [
        'monthly' => ['Mensile', 1],
        'bimonthly' => ['Bimestrale', 2],
        'quarterly' => ['Trimestrale', 3],
        'semiannual' => ['Semestrale', 6],
        'yearly' => ['Annuale', 12],
    ];

    /** @var array<string, string> */
    public const STATUSES = [
        'active' => 'Attivo',
        'paused' => 'In pausa',
        'suspended' => 'Sospeso',
        'cancelled' => 'Disdetto',
        'expired' => 'Scaduto',
    ];

    protected $fillable = [
        'number', 'customer_id', 'customer_site_id', 'name', 'status', 'period', 'start_date',
        'next_billing_date', 'billing_anchor_day', 'end_date', 'auto_renew', 'auto_issue',
        'payment_days', 'notice_days', 'expiry_notified_for', 'notes', 'created_by', 'align_to_calendar', 'auto_send',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'next_billing_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'expiry_notified_for' => 'immutable_date',
            'auto_renew' => 'boolean',
            'align_to_calendar' => 'boolean',
            'auto_issue' => 'boolean',
            'auto_send' => 'boolean',
            'billing_anchor_day' => 'integer',
            'payment_days' => 'integer',
            'notice_days' => 'integer',
        ];
    }

    protected static function newFactory(): SubscriptionFactory
    {
        return SubscriptionFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(SubscriptionRenewal::class)->orderByDesc('period_start');
    }

    /** Ancora in vita: può essere modificato e rinnovato. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('status', ['cancelled', 'expired']);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['cancelled', 'expired'], true);
    }

    public function months(): int
    {
        return self::PERIODS[$this->period][1];
    }

    /**
     * L'inizio del periodo successivo. Il giorno resta quello di partenza:
     * dal 31 gennaio si passa al 28 febbraio e poi di nuovo al 31 marzo.
     */
    public function periodAfter(CarbonInterface $date): CarbonImmutable
    {
        // Allineato al calendario: il prossimo inizio di mese, trimestre, anno...
        if ($this->align_to_calendar) {
            return $date->toImmutable()->startOfYear()->addMonthsNoOverflow((intdiv($date->month - 1, $this->months()) + 1) * $this->months());
        }

        $month = $date->toImmutable()->startOfMonth()->addMonthsNoOverflow($this->months());

        return $month->day(min($this->billing_anchor_day, $month->daysInMonth));
    }

    /**
     * Giorni fatturati e giorni del periodo intero. Diversi solo per il primo
     * periodo (o la ripresa) di un abbonamento allineato al calendario.
     *
     * @return array{int, int}
     */
    public function daysBilled(CarbonInterface $start): array
    {
        $next = $this->periodAfter($start);
        $days = (int) $start->toImmutable()->diffInDays($next);

        return [$days, $this->align_to_calendar ? (int) $next->subMonthsNoOverflow($this->months())->diffInDays($next) : $days];
    }

    /** L'ultimo giorno di validità; null finché si rinnova da solo. */
    public function endsOn(): ?CarbonImmutable
    {
        if ($this->end_date !== null) {
            return $this->end_date;
        }

        if ($this->auto_renew) {
            return null;
        }

        // Senza rinnovo automatico vale un periodo solo: quello già fatturato, o il primo.
        return ($this->renewals()->exists() ? $this->next_billing_date : $this->periodAfter($this->next_billing_date))->subDay();
    }

    /** Imponibile al mese, per il ricavo ricorrente. */
    public function monthlyNet(): string
    {
        return bcdiv($this->storedTotals()->net, (string) $this->months(), 6);
    }
}
