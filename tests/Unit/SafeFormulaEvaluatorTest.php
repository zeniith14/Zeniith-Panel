<?php

namespace Tests\Unit;

use App\Services\Documents\SafeFormulaEvaluator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SafeFormulaEvaluatorTest extends TestCase
{
    public function test_it_evaluates_basic_arithmetic(): void
    {
        $evaluator = new SafeFormulaEvaluator;

        $this->assertSame(7.0, $evaluator->evaluate('1 + 2 * 3', []));
        $this->assertSame(9.0, $evaluator->evaluate('(1 + 2) * 3', []));
        $this->assertSame(-5.0, $evaluator->evaluate('-5', []));
    }

    public function test_it_substitutes_placeholder_variables(): void
    {
        $evaluator = new SafeFormulaEvaluator;

        $value = $evaluator->evaluate('offer.monthly_price * (1 - quote.discount_percent / 100)', [
            'offer.monthly_price' => 100.0,
            'quote.discount_percent' => 10.0,
        ]);

        $this->assertSame(90.0, $value);
    }

    public function test_a_missing_variable_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SafeFormulaEvaluator)->evaluate('offer.monthly_price + 1', []);
    }

    public function test_division_by_zero_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SafeFormulaEvaluator)->evaluate('1 / 0', []);
    }

    public function test_unbalanced_parentheses_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SafeFormulaEvaluator)->evaluate('(1 + 2', []);
    }

    public function test_referenced_keys_lists_the_placeholders_used(): void
    {
        $keys = (new SafeFormulaEvaluator)->referencedKeys('offer.monthly_price * (1 - quote.discount_percent / 100)');

        $this->assertSame(['offer.monthly_price', 'quote.discount_percent'], $keys);
    }

    public function test_validate_syntax_accepts_a_well_formed_formula_without_real_values(): void
    {
        $this->expectNotToPerformAssertions();

        (new SafeFormulaEvaluator)->validateSyntax('offer.monthly_price * (1 - quote.discount_percent / 100)');
    }

    public function test_validate_syntax_rejects_a_malformed_formula(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SafeFormulaEvaluator)->validateSyntax('offer.monthly_price * (1 -');
    }
}
