<?php

namespace App\Support\Sales;

use InvalidArgumentException;
use RoundingMode;

/**
 * Unico posto in cui si calcolano importi e IVA, con numeri decimali esatti.
 * La riga si arrotonda a due decimali (metà per eccesso); l'IVA si calcola e
 * si arrotonda una volta per gruppo di aliquota, natura ed esigibilità.
 */
final class LineCalculator
{
    public const MAX_TOTAL = '9999999999.99';

    /**
     * @param  list<array<string, mixed>>  $lines  Con quantity, unit_price, discount_percent, tax_rate, tax_natura e tax_esigibilita.
     */
    public function calculate(array $lines): DocumentTotals
    {
        $computed = [];
        $groups = [];

        foreach (array_values($lines) as $index => $line) {
            $factor = bcdiv(bcsub('100', (string) $line['discount_percent'], 2), '100', 4);
            $exact = bcmul(bcmul((string) $line['quantity'], (string) $line['unit_price'], 12), $factor, 16);
            $net = bcadd(bcround($exact, 2, RoundingMode::HalfAwayFromZero), '0', 2);

            $computed[] = [...$line, 'position' => $index + 1, 'net_total' => $net];

            $key = bcadd((string) $line['tax_rate'], '0', 2).'|'.($line['tax_natura'] ?? '').'|'.$line['tax_esigibilita'];
            $groups[$key] ??= [
                'tax_rate' => bcadd((string) $line['tax_rate'], '0', 2),
                'tax_natura' => $line['tax_natura'] ?? null,
                'tax_esigibilita' => $line['tax_esigibilita'],
                'taxable_total' => '0.00',
            ];
            $groups[$key]['taxable_total'] = bcadd($groups[$key]['taxable_total'], $net, 2);
        }

        $summaries = array_map(fn (array $group): array => [
            ...$group,
            'tax_total' => bcadd(bcround(bcdiv(bcmul($group['taxable_total'], $group['tax_rate'], 4), '100', 6), 2, RoundingMode::HalfAwayFromZero), '0', 2),
        ], array_values($groups));

        $totals = DocumentTotals::fromStored($computed, $summaries);

        if (bccomp($totals->gross, self::MAX_TOTAL, 2) > 0) {
            throw new InvalidArgumentException('Il totale del documento è troppo grande.');
        }

        return $totals;
    }
}
