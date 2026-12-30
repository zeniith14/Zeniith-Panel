<?php

namespace App\Http\Requests;

use App\Enums\CatalogItemType;
use App\Models\CatalogItem;
use App\Support\Sales\LineRules;
use App\Support\Sequences\SequenceCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CatalogItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro i permessi catalog.create / catalog.edit.
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            // Vuoto = lo assegna la numerazione, o resta quello di prima.
            'sku' => ['nullable', ...SequenceCode::rules(CatalogItem::class, 'sku', $this->route('item'))],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:64', Rule::unique('catalog_items', 'barcode')->ignore($this->route('item'))],
            'type' => ['required', Rule::enum(CatalogItemType::class)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', 'string', 'max:20'],
            'base_price' => ['required', 'numeric', 'decimal:0,8', 'min:0', 'max:'.LineRules::MAX_PRICE],
            'tax_rate_id' => ['required', Rule::exists('tax_rates', 'id')],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...SequenceCode::messages('sku'), 'barcode.unique' => 'Un’altra voce ha già questo codice a barre.'];
    }

    /** @return array<string, mixed> */
    public function itemData(): array
    {
        $data = [...$this->validated(), 'is_active' => $this->boolean('is_active')];

        if (blank($data['sku'] ?? null)) {
            unset($data['sku']);
        }

        return $data;
    }
}
