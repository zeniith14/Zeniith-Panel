<?php

namespace Tests\Unit;

use App\Support\Sales\LineCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class LineCalculatorTest extends TestCase
{
    public function test_vat_is_rounded_once_per_rate_and_not_per_line(): void
    {
        // Tre righe da 0,02 al 22%: per riga l'IVA sarebbe 0,00, sul gruppo è 0,01.
        $totals = (new LineCalculator)->calculate(array_fill(0, 3, $this->line('1', '0.02')));

        $this->assertSame(['0.06', '0.01', '0.07'], [$totals->net, $totals->tax, $totals->gross]);
    }

    public function test_half_cents_round_up_and_rates_stay_separate(): void
    {
        $totals = (new LineCalculator)->calculate([
            $this->line('1', '1.005'),
            $this->line('3', '0.12345678', discount: '10'),
            $this->line('1', '100', rate: '0', natura: 'N4'),
        ]);

        $this->assertSame(['1.01', '0.33', '100.00'], array_column($totals->lines, 'net_total'));
        $this->assertSame(['101.34', '0.29', '101.63'], [$totals->net, $totals->tax, $totals->gross]);
        $this->assertCount(2, $totals->summaries);
    }

    public function test_a_total_that_does_not_fit_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new LineCalculator)->calculate([$this->line('999999', '999999.99999999')]);
    }

    /** @return array<string, string|null> */
    private function line(string $quantity, string $price, string $discount = '0', string $rate = '22', ?string $natura = null): array
    {
        return ['quantity' => $quantity, 'unit_price' => $price, 'discount_percent' => $discount, 'tax_rate' => $rate, 'tax_natura' => $natura, 'tax_esigibilita' => 'I'];
    }
}
