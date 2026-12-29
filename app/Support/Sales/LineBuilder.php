<?php

namespace App\Support\Sales;

use App\Contracts\PriceResolver;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\TaxRate;
use InvalidArgumentException;

/**
 * Trasforma le righe scritte in un modulo (già validate con LineRules) nelle
 * righe del documento: completa dal catalogo ciò che manca e copia i dati.
 */
final class LineBuilder
{
    public function __construct(private readonly PriceResolver $prices, private readonly LineCalculator $calculator) {}

    /** @param  array<int|string, array<string, mixed>>  $input */
    public function build(array $input, ?Customer $customer): DocumentTotals
    {
        $input = array_values($input);
        $items = CatalogItem::query()->findMany(array_filter(array_column($input, 'catalog_item_id')))->keyBy('id');
        $rates = TaxRate::query()->get()->keyBy('id');

        return $this->calculator->calculate(array_map(function (array $line) use ($items, $rates, $customer): array {
            $item = filled($line['catalog_item_id'] ?? null) ? $items->get((int) $line['catalog_item_id']) : null;
            $price = $item !== null ? $this->prices->resolve($item, $customer) : null;
            $rate = $rates->get((int) (filled($line['tax_rate_id'] ?? null) ? $line['tax_rate_id'] : $item?->tax_rate_id)) ?? TaxRate::default()
                ?? throw new InvalidArgumentException('Serve almeno un\'aliquota IVA attiva (Impostazioni, Aliquote IVA).');

            return [
                'catalog_item_id' => $item?->id,
                'sku' => $item?->sku,
                'description' => filled($line['description'] ?? null) ? trim($line['description']) : $item->name,
                'unit' => filled($line['unit'] ?? null) ? $line['unit'] : $item?->unit,
                'quantity' => self::decimal($line['quantity'] ?? 1),
                'unit_price' => self::decimal(filled($line['unit_price'] ?? null) ? $line['unit_price'] : $price['unit_price']),
                'discount_percent' => self::decimal(filled($line['discount_percent'] ?? null) ? $line['discount_percent'] : ($price['discount_percent'] ?? 0)),
                'tax_rate_id' => $rate->id,
                'tax_rate' => (string) $rate->rate,
                'tax_natura' => $rate->natura,
                'tax_esigibilita' => $rate->esigibilita,
            ];
        }, $input));
    }

    /** bcmath non accetta la notazione scientifica dei float. */
    private static function decimal(mixed $value): string
    {
        return is_string($value) ? trim($value) : number_format((float) $value, 8, '.', '');
    }
}
