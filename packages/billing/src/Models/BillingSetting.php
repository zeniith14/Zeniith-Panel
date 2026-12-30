<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dati fiscali e coordinate aziendali dell'emittente per PDF, email e XML FatturaPA.
 */
class BillingSetting extends Model
{
    public const TAX_REGIMES = [
        'RF01' => 'RF01 — Ordinario',
        'RF02' => 'RF02 — Contribuenti minimi',
        'RF04' => 'RF04 — Agricoltura e attività connesse',
        'RF18' => 'RF18 — Altro',
        'RF19' => 'RF19 — Forfettario',
    ];

    public const PAYMENT_METHODS = [
        'MP05' => 'Bonifico bancario (MP05)',
        'MP01' => 'Contanti (MP01)',
        'MP02' => 'Assegno (MP02)',
        'MP08' => 'Carta di pagamento (MP08)',
        'MP12' => 'RIBA (MP12)',
        'MP19' => 'SEPA Direct Debit (MP19)',
    ];

    protected $fillable = [
        'company_name',
        'vat_number',
        'fiscal_code',
        'tax_regime',
        'address',
        'postal_code',
        'city',
        'province',
        'country',
        'email',
        'pec',
        'phone',
        'iban',
        'bank_name',
        'default_payment_terms_days',
        'default_payment_method',
        'footer_notes',
        'sdi_transmitter_country',
        'sdi_transmitter_code',
    ];

    protected function casts(): array
    {
        return [
            'default_payment_terms_days' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new self([
            'company_name' => config('app.name', 'Zeniith Panel'),
            'tax_regime' => 'RF01',
            'country' => 'IT',
            'default_payment_terms_days' => 30,
            'default_payment_method' => 'MP05',
            'sdi_transmitter_country' => 'IT',
        ]);
    }

    /** Partita IVA ripulita dal prefisso IT e dagli spazi. */
    public function cleanVatNumber(): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', (string) $this->vat_number) ?? '';

        if (str_starts_with(strtoupper($clean), 'IT') && strlen($clean) > 2) {
            return substr($clean, 2);
        }

        return $clean;
    }

    public function fullAddress(): string
    {
        return trim(collect([
            $this->address,
            trim(implode(' ', array_filter([$this->postal_code, $this->city, $this->province ? "({$this->province})" : null]))),
        ])->filter()->implode(' — '));
    }
}
