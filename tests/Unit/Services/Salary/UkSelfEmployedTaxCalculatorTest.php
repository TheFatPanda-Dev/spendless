<?php

namespace Tests\Unit\Services\Salary;

use App\Services\Salary\UkSelfEmployedTaxCalculator;
use Tests\TestCase;

class UkSelfEmployedTaxCalculatorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return [
            'monthly_income' => 5000.0,
            'monthly_expenses' => 0.0,
            'use_trading_allowance' => false,
            'pension_contributions' => 0.0,
            'student_loan' => 'none',
            'postgraduate_loan' => false,
            'voluntary_class_2' => false,
            'first_year' => true,
            ...$overrides,
        ];
    }

    public function test_a_higher_rate_sole_trader_pays_income_tax_and_class_4(): void
    {
        $result = app(UkSelfEmployedTaxCalculator::class)->calculate($this->input());

        $this->assertSame(60000.0, $result['profit']);
        $this->assertSame(11432.0, $result['income_tax']);
        $this->assertSame(2456.6, $result['class_4']);
        $this->assertSame(13888.6, $result['bill']);
        $this->assertSame(6944.3, $result['payment_on_account']);
        $this->assertSame(20832.9, $result['due_january']);
        $this->assertSame(2028, $result['due_january_year']);
        $this->assertSame(46111.4, $result['take_home']);
    }

    public function test_expenses_are_deducted_before_tax(): void
    {
        $result = app(UkSelfEmployedTaxCalculator::class)->calculate($this->input([
            'monthly_income' => 58000 / 12,
            'monthly_expenses' => 5000 / 12,
        ]));

        $this->assertSame(53000.0, $result['profit']);
        $this->assertSame(10948.6, $result['bill']);
    }

    public function test_the_trading_allowance_replaces_expenses(): void
    {
        $result = app(UkSelfEmployedTaxCalculator::class)->calculate($this->input([
            'monthly_expenses' => 300.0,
            'use_trading_allowance' => true,
        ]));

        $this->assertSame(1000.0, $result['deduction']);
        $this->assertSame(59000.0, $result['profit']);
    }

    public function test_the_personal_allowance_tapers_away_above_100000(): void
    {
        $calculator = app(UkSelfEmployedTaxCalculator::class);

        $this->assertSame(7570.0, $calculator->calculate($this->input(['monthly_income' => 110000 / 12]))['personal_allowance']);
        $this->assertSame(0.0, $calculator->calculate($this->input(['monthly_income' => 12500.0]))['personal_allowance']);
    }

    public function test_pension_contributions_extend_the_basic_rate_band(): void
    {
        $calculator = app(UkSelfEmployedTaxCalculator::class);

        $without = $calculator->calculate($this->input());
        $with = $calculator->calculate($this->input(['pension_contributions' => 5000.0]));

        $this->assertSame(round($without['income_tax'] - 1000, 2), $with['income_tax']);
    }

    public function test_student_loans_are_repaid_over_the_threshold(): void
    {
        $result = app(UkSelfEmployedTaxCalculator::class)->calculate($this->input([
            'student_loan' => 'plan_2',
            'postgraduate_loan' => true,
        ]));

        $this->assertSame(floor((60000 - 29385) * 0.09) + floor((60000 - 21000) * 0.06), $result['student_loans']);
    }

    public function test_voluntary_class_2_only_applies_below_the_small_profits_threshold(): void
    {
        $calculator = app(UkSelfEmployedTaxCalculator::class);

        $low = $calculator->calculate($this->input(['monthly_income' => 500.0, 'voluntary_class_2' => true]));
        $high = $calculator->calculate($this->input(['voluntary_class_2' => true]));

        $this->assertSame(189.8, $low['class_2']);
        $this->assertSame(0.0, $low['payment_on_account']);
        $this->assertSame(0.0, $high['class_2']);
        $this->assertTrue($high['class_2_treated_as_paid']);
    }

    public function test_after_the_first_year_january_only_brings_the_next_payment_on_account(): void
    {
        $result = app(UkSelfEmployedTaxCalculator::class)->calculate($this->input(['first_year' => false]));

        $this->assertSame($result['payment_on_account'], $result['due_january']);
    }
}
