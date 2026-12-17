<?php

namespace Tests\Unit\Services\Salary;

use App\Services\Salary\CountryComparison;
use Tests\TestCase;

class CountryComparisonTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function slovenia(): array
    {
        return [
            'mode' => 'net',
            'amount' => 2800.0,
            'health_contribution_from_target' => true,
            'years_of_service' => 5,
            'seniority_rate' => 0.005,
            'children' => 0,
            'other_dependants' => 0,
            'meal_per_day' => 7.96,
            'working_days' => 21,
            'commuting' => 140.0,
            'company_car' => true,
            'car_value' => 30000.0,
            'car_year' => 1,
            'car_electric' => false,
            'car_short_distance' => false,
            'car_fuel_paid' => true,
            'holiday_allowance' => 1481.88,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unitedKingdom(): array
    {
        return [
            'monthly_income' => 9000.0,
            'monthly_expenses' => 500.0,
            'use_trading_allowance' => true,
            'pension_contributions' => 0.0,
            'student_loan' => 'none',
            'postgraduate_loan' => false,
            'voluntary_class_2' => false,
            'first_year' => true,
        ];
    }

    public function test_the_same_income_is_taxed_as_a_slovenian_salary_and_a_uk_profit(): void
    {
        $result = app(CountryComparison::class)->compare(60000.0, 1.17, $this->slovenia(), $this->unitedKingdom());

        $this->assertSame(60000.0, $result['slovenia']['gross']);
        $this->assertSame(13860.0, $result['slovenia']['parts'][0]['amount']);
        $this->assertSame(10420.44, $result['slovenia']['parts'][1]['amount']);
        $this->assertSame(472.32, $result['slovenia']['parts'][2]['amount']);
        $this->assertSame(35247.24, $result['slovenia']['kept']);

        $this->assertSame(51282.0, $result['income_in_pounds']);
        $this->assertSame(
            $result['united_kingdom']['kept'],
            round($result['income_in_pounds'] - array_sum(array_column($result['united_kingdom']['parts'], 'amount')), 2),
        );
        $this->assertSame(51282.0, $result['united_kingdom']['gross']);
        $this->assertSame(41054.96, $result['united_kingdom']['kept']);
        $this->assertSame(48034.30, $result['united_kingdom']['kept_in_euros']);
        $this->assertSame(12787.06, $result['difference']);
    }

    public function test_student_loans_show_up_on_the_uk_side_only_when_there_are_any(): void
    {
        $comparison = app(CountryComparison::class);

        $without = $comparison->compare(60000.0, 1.17, $this->slovenia(), $this->unitedKingdom());
        $with = $comparison->compare(60000.0, 1.17, $this->slovenia(), ['student_loan' => 'plan_2'] + $this->unitedKingdom());

        $this->assertCount(2, $without['united_kingdom']['parts']);
        $this->assertCount(3, $with['united_kingdom']['parts']);
        $this->assertSame('student_loans', $with['united_kingdom']['parts'][2]['key']);
    }
}
