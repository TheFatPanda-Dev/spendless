<?php

namespace Tests\Unit\Services\Salary;

use App\Services\Salary\SlovenianPayslipCalculator;
use Tests\TestCase;

class SlovenianPayslipCalculatorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return [
            'mode' => 'gross',
            'amount' => 4000.0,
            'health_contribution_from_target' => true,
            'years_of_service' => 5,
            'seniority_rate' => 0.005,
            'children' => 0,
            'other_dependants' => 0,
            'meal_per_day' => 7.96,
            'working_days' => 21,
            'commuting' => 140.0,
            'company_car' => false,
            'car_value' => 8000.0,
            'car_year' => 7,
            'car_electric' => false,
            'car_short_distance' => false,
            'car_fuel_paid' => true,
            'holiday_allowance' => 1481.88,
            ...$overrides,
        ];
    }

    public function test_a_gross_salary_becomes_a_full_payslip(): void
    {
        $result = app(SlovenianPayslipCalculator::class)->calculate($this->input(['amount' => 4061.03]));

        $this->assertSame(4061.03, $result['gross']);
        $this->assertSame(3961.98, $result['base_salary']);
        $this->assertSame(99.05, $result['seniority_bonus']);
        $this->assertSame(938.10, $result['employee_contributions']);
        $this->assertSame(2660.27, $result['tax_base']);
        $this->assertSame(630.09, $result['income_tax']);
        $this->assertSame(2492.84, $result['net']);
        $this->assertSame(167.16, $result['meal']);
        $this->assertSame(2800.0, $result['net_with_allowances']);
        $this->assertSame(2760.64, $result['payout']);
        $this->assertSame(694.43, $result['employer_contributions']);
        $this->assertSame(5062.62, $result['monthly_cost']);
        $this->assertSame(740.94, $result['winter_allowance']);
        $this->assertSame(62974.26, $result['annual_cost']);
        $this->assertFalse($result['below_minimum_base']);
    }

    public function test_a_net_target_finds_the_lowest_gross_salary_that_reaches_it(): void
    {
        $calculator = app(SlovenianPayslipCalculator::class);

        $result = $calculator->calculate($this->input(['mode' => 'net', 'amount' => 2800.0]));
        $oneCentLess = $calculator->calculate($this->input(['amount' => round($result['gross'] - 0.01, 2)]));

        $this->assertGreaterThanOrEqual(2800.0, $result['net_with_allowances']);
        $this->assertLessThan(2800.0, $oneCentLess['net_with_allowances']);
        $this->assertSame(2760.64, $result['payout']);
    }

    public function test_the_target_can_be_the_amount_paid_after_the_health_contribution(): void
    {
        $result = app(SlovenianPayslipCalculator::class)->calculate($this->input([
            'mode' => 'net',
            'amount' => 2800.0,
            'health_contribution_from_target' => false,
            'commuting' => 0.0,
        ]));

        $this->assertSame(2800.0, $result['payout']);
        $this->assertSame(2839.36, $result['net_with_allowances']);
    }

    public function test_a_company_car_adds_its_benefit_to_the_contribution_and_tax_base(): void
    {
        $result = app(SlovenianPayslipCalculator::class)->calculate($this->input([
            'amount' => 4444.42,
            'commuting' => 0.0,
            'company_car' => true,
        ]));

        $this->assertSame(37.5, $result['car_benefit']);
        $this->assertSame(1035.32, $result['employee_contributions']);
        $this->assertSame(736.90, $result['income_tax']);
        $this->assertSame(2672.20, $result['net']);
        $this->assertSame(2800.0, $result['payout']);
    }

    public function test_an_electric_car_with_short_private_trips_has_a_smaller_benefit(): void
    {
        $result = app(SlovenianPayslipCalculator::class)->calculate($this->input([
            'company_car' => true,
            'car_value' => 40000.0,
            'car_year' => 1,
            'car_electric' => true,
            'car_short_distance' => true,
        ]));

        $this->assertSame(150.0, $result['car_benefit']);
    }

    public function test_dependent_children_lower_the_tax(): void
    {
        $calculator = app(SlovenianPayslipCalculator::class);

        $single = $calculator->calculate($this->input());
        $twoChildren = $calculator->calculate($this->input(['children' => 2]));

        $this->assertSame(round($single['tax_base'] - 249.65 - 271.40, 2), $twoChildren['tax_base']);
        $this->assertLessThan($single['income_tax'], $twoChildren['income_tax']);
    }

    public function test_the_minimum_wage_gets_the_additional_allowance_and_minimum_contribution_base(): void
    {
        $result = app(SlovenianPayslipCalculator::class)->calculate($this->input([
            'amount' => 1400.0,
            'years_of_service' => 0,
        ]));

        $this->assertTrue($result['below_minimum_base']);
        $this->assertSame(323.40, $result['employee_contributions']);
        $this->assertSame(288.28, $result['employer_contributions']);
        $this->assertSame(round(1400 - 323.40 - 462.66 - (1736.03 - 1.17259 * 1400), 2), $result['tax_base']);
    }
}
