<?php

namespace Modules\DaneaSync\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DaneaSyncRequest extends FormRequest
{
    /** @var array<int, string> */
    private const PROFILE_KEYS = [
        'name', 'address', 'postal_code', 'city', 'province', 'region', 'country',
        'contact', 'phone', 'mobile', 'fax', 'email', 'pec', 'fiscal_code', 'vat_number',
        'is_customer', 'is_supplier', 'default_discounts', 'default_price_list_id',
        'default_payment', 'default_bank_details', 'default_company_bank',
        'sdd_collection_type', 'sdd_mandate_date', 'credit_limit', 'default_agent',
        'default_withholding_tax', 'send_documents_by_email', 'default_vat_code',
        'declaration_of_intent_code', 'declaration_of_intent_date', 'default_account',
        'default_shipping_terms', 'default_carrier', 'default_notes', 'new_document_warning',
        'website', 'web_login', 'extra1', 'extra2', 'extra3', 'extra4', 'extra5', 'extra6',
        'notes', 'loyalty_card_code', 'loyalty_start_points', 'loyalty_earned_points',
        'loyalty_redeemed_points', 'temporary_deleted', 'e_invoice_office_code',
        'e_invoice_admin_reference',
    ];

    public function authorize(): bool
    {
        // La rotta machine-to-machine è già protetta dal middleware danea.token.
        return true;
    }

    public function rules(): array
    {
        return [
            'source_checksum' => ['required', 'string', 'size:64', 'regex:/\A[0-9a-f]{64}\z/i'],
            'sync_command_id' => [
                'nullable',
                'integer',
                Rule::exists('danea_sync_commands', 'id')->where('status', 'processing'),
            ],
            'customers' => ['present', 'array', 'max:1000'],
            'customers.*' => ['array:danea_code,danea_internal_id,profile,sites,contacts'],
            'customers.*.danea_code' => ['required', 'string', 'max:50', 'distinct:strict'],
            'customers.*.danea_internal_id' => ['required', 'integer', 'distinct:strict'],
            'customers.*.sites' => ['sometimes', 'array', 'min:1', 'max:100'],
            'customers.*.sites.*' => [
                'array:danea_site_key,danea_destination_id,type,name,address,postal_code,city,province,country,data',
            ],
            'customers.*.sites.*.danea_site_key' => ['required', 'string', 'max:100'],
            'customers.*.sites.*.danea_destination_id' => ['nullable', 'string', 'max:100'],
            'customers.*.sites.*.type' => ['required', Rule::in(['legal', 'operational'])],
            'customers.*.sites.*.name' => ['required', 'string', 'max:255'],
            'customers.*.sites.*.address' => ['nullable', 'string', 'max:255'],
            'customers.*.sites.*.postal_code' => ['nullable', 'string', 'max:10'],
            'customers.*.sites.*.city' => ['nullable', 'string', 'max:255'],
            'customers.*.sites.*.province' => ['nullable', 'string', 'max:2'],
            'customers.*.sites.*.country' => ['nullable', 'string', 'max:255'],
            'customers.*.sites.*.data' => ['required', 'array', 'max:200'],
            'customers.*.sites.*.data.*' => ['nullable'],
            'customers.*.contacts' => ['sometimes', 'array', 'max:200'],
            'customers.*.contacts.*' => [
                'array:danea_contact_key,name,is_admin_reference,phone,mobile,fax,email,pec,notes,data',
            ],
            'customers.*.contacts.*.danea_contact_key' => ['required', 'string', 'max:100'],
            'customers.*.contacts.*.name' => ['nullable', 'string', 'max:255'],
            'customers.*.contacts.*.is_admin_reference' => ['required', 'boolean'],
            'customers.*.contacts.*.phone' => ['nullable', 'string', 'max:50'],
            'customers.*.contacts.*.mobile' => ['nullable', 'string', 'max:50'],
            'customers.*.contacts.*.fax' => ['nullable', 'string', 'max:50'],
            'customers.*.contacts.*.email' => ['nullable', 'string', 'max:255'],
            'customers.*.contacts.*.pec' => ['nullable', 'string', 'max:255'],
            'customers.*.contacts.*.notes' => ['nullable', 'string', 'max:20000'],
            'customers.*.contacts.*.data' => ['required', 'array', 'max:100'],
            'customers.*.contacts.*.data.*' => ['nullable'],
            'customers.*.profile' => ['required', 'array:'.implode(',', self::PROFILE_KEYS)],
            'customers.*.profile.name' => ['required', 'string', 'max:255'],
            'customers.*.profile.address' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.postal_code' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.city' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.province' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.region' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.country' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.contact' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.phone' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.mobile' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.fax' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.email' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.pec' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.fiscal_code' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.vat_number' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.is_customer' => ['required', 'boolean'],
            'customers.*.profile.is_supplier' => ['required', 'boolean'],
            'customers.*.profile.default_discounts' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.default_price_list_id' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.default_payment' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.default_bank_details' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.default_company_bank' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.sdd_collection_type' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.sdd_mandate_date' => ['nullable', 'date_format:Y-m-d'],
            'customers.*.profile.credit_limit' => ['nullable', 'numeric'],
            'customers.*.profile.default_agent' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.default_withholding_tax' => ['required', 'boolean'],
            'customers.*.profile.send_documents_by_email' => ['required', 'boolean'],
            'customers.*.profile.default_vat_code' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.declaration_of_intent_code' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.declaration_of_intent_date' => ['nullable', 'date_format:Y-m-d'],
            'customers.*.profile.default_account' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.default_shipping_terms' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.default_carrier' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.default_notes' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.new_document_warning' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.website' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.web_login' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.extra1' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.extra2' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.extra3' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.extra4' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.extra5' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.extra6' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.notes' => ['nullable', 'string', 'max:20000'],
            'customers.*.profile.loyalty_card_code' => ['nullable', 'string', 'max:50'],
            'customers.*.profile.loyalty_start_points' => ['nullable', 'integer'],
            'customers.*.profile.loyalty_earned_points' => ['nullable', 'integer'],
            'customers.*.profile.loyalty_redeemed_points' => ['nullable', 'integer'],
            'customers.*.profile.temporary_deleted' => ['required', 'boolean'],
            'customers.*.profile.e_invoice_office_code' => ['nullable', 'string', 'max:255'],
            'customers.*.profile.e_invoice_admin_reference' => ['nullable', 'string', 'max:20'],
            'excluded_danea_codes' => ['present', 'array', 'max:1000'],
            'excluded_danea_codes.*' => ['required', 'string', 'max:50', 'distinct:strict'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $customers = $this->input('customers', []);
                $excludedCodes = collect($this->input('excluded_danea_codes', []))
                    ->map(fn (mixed $code): string => Str::upper(trim((string) $code)));

                if ($customers === [] && $excludedCodes->isEmpty()) {
                    $validator->errors()->add('customers', 'La sincronizzazione Danea non contiene alcun cliente.');
                }

                foreach ($customers as $index => $customer) {
                    $code = Str::upper(trim((string) ($customer['danea_code'] ?? '')));
                    $extra1 = Str::upper(trim((string) data_get($customer, 'profile.extra1', '')));
                    $sites = collect($customer['sites'] ?? []);

                    if ($extra1 === 'NO') {
                        $validator->errors()->add(
                            "customers.{$index}.profile.extra1",
                            'I clienti con Extra1 impostato a NO devono essere inviati solo tra i codici esclusi.'
                        );
                    }

                    if ($code !== '' && $excludedCodes->containsStrict($code)) {
                        $validator->errors()->add(
                            "customers.{$index}.danea_code",
                            'Lo stesso codice Danea non può essere contemporaneamente importato ed escluso.'
                        );
                    }

                    if (array_key_exists('sites', $customer)) {
                        $siteKeys = $sites
                            ->pluck('danea_site_key')
                            ->map(fn (mixed $key): string => trim((string) $key));

                        if ($siteKeys->filter()->duplicatesStrict()->isNotEmpty()) {
                            $validator->errors()->add(
                                "customers.{$index}.sites",
                                'Le sedi dello stesso cliente devono avere chiavi Danea univoche.'
                            );
                        }

                        $legalSites = $sites->where('type', 'legal');
                        if ($legalSites->count() !== 1
                            || (string) data_get($legalSites->first(), 'danea_site_key') !== 'legal') {
                            $validator->errors()->add(
                                "customers.{$index}.sites",
                                'Ogni cliente deve contenere una sola sede legale con chiave legal.'
                            );
                        }
                    }

                    if (array_key_exists('contacts', $customer)) {
                        $contactKeys = collect($customer['contacts'])
                            ->pluck('danea_contact_key')
                            ->map(fn (mixed $key): string => trim((string) $key));

                        if ($contactKeys->filter()->duplicatesStrict()->isNotEmpty()) {
                            $validator->errors()->add(
                                "customers.{$index}.contacts",
                                'I contatti dello stesso cliente devono avere chiavi Danea univoche.'
                            );
                        }
                    }
                }
            },
        ];
    }
}
