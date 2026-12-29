<?php

namespace App\Support\Sales;

use Illuminate\Validation\Rule;

/** Regole di validazione delle righe di un documento. */
final class LineRules
{
    /** Quattordici cifre in tutto: oltre, su SQLite si perdono decimali. */
    public const MAX_PRICE = '999999.99999999';

    /** @return array<string, array<int, mixed>> */
    public static function rules(string $field = 'lines'): array
    {
        return [
            $field => ['array', 'max:200'],
            "{$field}.*.catalog_item_id" => ['nullable', Rule::exists('catalog_items', 'id')->where('is_active', true)],
            "{$field}.*.description" => ["required_without:{$field}.*.catalog_item_id", 'nullable', 'string', 'max:2000'],
            "{$field}.*.unit" => ['nullable', 'string', 'max:20'],
            "{$field}.*.quantity" => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            "{$field}.*.unit_price" => ["required_without:{$field}.*.catalog_item_id", 'nullable', 'numeric', 'decimal:0,8', 'min:0', 'max:'.self::MAX_PRICE],
            "{$field}.*.discount_percent" => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            "{$field}.*.tax_rate_id" => ['nullable', Rule::exists('tax_rates', 'id')->where('is_active', true)],
        ];
    }

    /**
     * Toglie le righe lasciate del tutto vuote nel modulo.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function withoutBlankRows(mixed $lines): array
    {
        return array_values(array_filter(
            is_array($lines) ? $lines : [],
            fn (mixed $line): bool => is_array($line) && collect($line)->only(['catalog_item_id', 'description', 'unit_price'])->contains(fn (mixed $value): bool => filled($value)),
        ));
    }
}
