<?php

namespace Tests\Unit;

use App\Support\Sales\LineCalculator;
use PHPUnit\Framework\TestCase;

/** Verifica il calcolo esatto con importi negativi per le note di credito. */
class CreditNoteCalculationTest extends TestCase
{
    public function test_negative_lines_calculate_exact_negative_totals_and_rounding(): void
    {
        $calculator = new LineCalculator;

        $totals = $calculator->calculate([
            [
                'description' => 'Storno canone con sconto',
                'quantity' => '1',
                'unit_price' => '-10.005',
                'discount_percent' => '0',
                'tax_rate' => '22.00',
                'tax_natura' => null,
                'tax_esigibilita' => 'I',
            ],
            [
                'description' => 'Storno esente',
                'quantity' => '2',
                'unit_price' => '-50.00',
                'discount_percent' => '10',
                'tax_rate' => '0.00',
                'tax_natura' => 'N4',
                'tax_esigibilita' => 'I',
            ],
        ]);

        // -10.005 arrotondato half away from zero = -10.01; IVA 22% = -2.2022 -> -2.20
        // 2 * -50 * 0.90 = -90.00; IVA 0% = 0.00
        $this->assertSame('-10.01', $totals->lines[0]['net_total']);
        $this->assertSame('-90.00', $totals->lines[1]['net_total']);
        $this->assertSame('-100.01', $totals->net);
        $this->assertSame('-2.20', $totals->tax);
        $this->assertSame('-102.21', $totals->gross);
    }
}
