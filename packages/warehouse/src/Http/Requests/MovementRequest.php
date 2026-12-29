<?php

namespace Modules\Warehouse\Http\Requests;

use App\Support\Sales\LineRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Warehouse\Models\StockMovement;

class MovementRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Un pezzo per riga: "seriale" oppure "seriale;MAC".
        $units = [];

        foreach (preg_split('/\R/', (string) $this->input('serials')) as $line) {
            [$serial, $mac] = array_pad(array_map('trim', explode(';', $line, 2)), 2, '');

            if ($serial !== '') {
                $units[] = ['serial' => $serial, 'mac' => $mac === '' ? null : $mac];
            }
        }

        $this->merge(['units' => $units]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $activeWarehouse = Rule::exists('warehouses', 'id')->where('is_active', true);

        return [
            'type' => ['required', Rule::in(array_keys(StockMovement::TYPES))],
            'catalog_item_id' => ['required', Rule::exists('catalog_items', 'id')->where('type', 'product')],
            'warehouse_id' => ['required', $activeWarehouse],
            'to_warehouse_id' => ['nullable', 'required_if:type,transfer', $activeWarehouse],
            'quantity' => ['nullable', 'numeric', 'decimal:0,4', 'between:-999999,999999'],
            'unit_cost' => ['nullable', 'numeric', 'decimal:0,8', 'min:0', 'max:'.LineRules::MAX_PRICE],
            'reason' => ['required', 'string', 'max:255'],
            'reference_type' => ['nullable', 'required_with:reference', Rule::in(array_keys(StockMovement::REFERENCES))],
            'reference' => ['nullable', 'string', 'max:100'],
            'customer_site_id' => ['nullable', 'exists:customer_sites,id'],
            'asset_profile_id' => ['nullable', 'exists:asset_profiles,id'],
            'units' => ['array', 'max:500'],
            'units.*.serial' => ['required', 'string', 'max:100', 'distinct'],
            'units.*.mac' => ['nullable', 'string', 'max:50'],
        ];
    }
}
