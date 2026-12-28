<?php

namespace Modules\DaneaSync\Models;

use App\Models\Customer;
use Database\Factories\DaneaCustomerProfileFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DaneaCustomerProfile extends Model
{
    /** @use HasFactory<DaneaCustomerProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'danea_internal_id',
        'danea_code',
        'name',
        'address',
        'postal_code',
        'city',
        'province',
        'region',
        'country',
        'contact',
        'phone',
        'mobile',
        'fax',
        'email',
        'pec',
        'fiscal_code',
        'vat_number',
        'is_customer',
        'is_supplier',
        'default_discounts',
        'default_price_list_id',
        'default_payment',
        'default_bank_details',
        'default_company_bank',
        'sdd_collection_type',
        'sdd_mandate_date',
        'credit_limit',
        'default_agent',
        'default_withholding_tax',
        'send_documents_by_email',
        'default_vat_code',
        'declaration_of_intent_code',
        'declaration_of_intent_date',
        'default_account',
        'default_shipping_terms',
        'default_carrier',
        'default_notes',
        'new_document_warning',
        'website',
        'web_login',
        'extra1',
        'extra2',
        'extra3',
        'extra4',
        'extra5',
        'extra6',
        'notes',
        'loyalty_card_code',
        'loyalty_start_points',
        'loyalty_earned_points',
        'loyalty_redeemed_points',
        'temporary_deleted',
        'e_invoice_office_code',
        'e_invoice_admin_reference',
        'source_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'sdd_mandate_date' => 'date',
            'credit_limit' => 'decimal:4',
            'default_withholding_tax' => 'boolean',
            'send_documents_by_email' => 'boolean',
            'declaration_of_intent_date' => 'date',
            'temporary_deleted' => 'boolean',
            'source_synced_at' => 'datetime',
            // Coordinate bancarie del cliente (IBAN, banca d'appoggio): mai
            // in chiaro nel DB, stesso principio già adottato per il token
            // Zabbix (CustomerSite::zabbix_auth_token).
            'default_bank_details' => 'encrypted',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected static function newFactory(): Factory
    {
        return DaneaCustomerProfileFactory::new();
    }
}
