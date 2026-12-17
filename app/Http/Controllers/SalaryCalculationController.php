<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalaryCalculationRequest;
use App\Services\Currency\FreeCurrencyApi;
use App\Services\Salary\CountryComparison;
use App\Services\Salary\SlovenianPayslipCalculator;
use App\Services\Salary\UkSelfEmployedTaxCalculator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a salary is worth in each country: a Slovenian employee's payslip with the
 * employer's cost, and a UK sole trader's yearly Self Assessment bill.
 */
class SalaryCalculationController extends Controller
{
    public function __invoke(
        SalaryCalculationRequest $request,
        SlovenianPayslipCalculator $slovenia,
        UkSelfEmployedTaxCalculator $unitedKingdom,
        CountryComparison $comparison,
        FreeCurrencyApi $currencies,
    ): Response {
        $sloveniaInput = $request->slovenia();
        $sloveniaCalculation = [...$sloveniaInput, 'seniority_rate' => $sloveniaInput['seniority_percent'] / 100];
        $unitedKingdomInput = $request->unitedKingdom();
        $sloveniaConfig = config('salary.slovenia');
        $unitedKingdomConfig = config('salary.united_kingdom');

        return Inertia::render('salary/index', [
            'country' => $request->country(),
            'slovenia' => [
                'input' => $sloveniaInput,
                'result' => $slovenia->calculate($sloveniaCalculation),
                'offers' => $this->offers($slovenia, $sloveniaCalculation),
                'parameters' => [
                    'year' => $sloveniaConfig['year'],
                    'meal_allowance_limit' => $sloveniaConfig['meal_allowance_limit'],
                    'commuting_allowance_minimum' => $sloveniaConfig['commuting_allowance_minimum'],
                    'minimum_wage' => $sloveniaConfig['minimum_wage'],
                    'average_monthly_salary' => $sloveniaConfig['average_monthly_salary'],
                    'compulsory_health_contribution' => $sloveniaConfig['compulsory_health_contribution'],
                ],
            ],
            'unitedKingdom' => [
                'input' => $unitedKingdomInput,
                'result' => $unitedKingdom->calculate($unitedKingdomInput),
                'parameters' => [
                    'tax_year' => $unitedKingdomConfig['tax_year'],
                    'region' => $unitedKingdomConfig['region'],
                    'trading_allowance' => $unitedKingdomConfig['trading_allowance'],
                    'small_profits_threshold' => $unitedKingdomConfig['class_2']['small_profits_threshold'],
                    'student_loans' => collect($unitedKingdomConfig['student_loans'])
                        ->map(fn (array $plan, string $key): array => ['value' => $key, 'label' => $plan['label'], 'threshold' => $plan['threshold']])
                        ->values(),
                ],
            ],
            'comparison' => [
                'input' => $request->comparison(),
                'result' => $comparison->compare(
                    $request->comparison()['annual_income'],
                    (float) ($currencies->eurPerUnit(['GBP'])['GBP'] ?? 0),
                    $sloveniaCalculation,
                    $unitedKingdomInput,
                ),
            ],
        ]);
    }

    /**
     * Payslips for five amounts around the one entered, a step apart, in the same mode.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function offers(SlovenianPayslipCalculator $slovenia, array $input): array
    {
        $step = $input['offer_step'];
        $rows = collect(range(-2, 2))
            ->map(fn (int $offset): float => round($input['amount'] + $offset * $step, 2))
            ->filter(fn (float $amount): bool => $amount > 0)
            ->map(function (float $amount) use ($slovenia, $input): array {
                $result = $slovenia->calculate([...$input, 'amount' => $amount]);

                return [
                    'amount' => $amount,
                    'current' => $amount === round($input['amount'], 2),
                    'gross' => $result['gross'],
                    'employee_contributions' => $result['employee_contributions'],
                    'income_tax' => $result['income_tax'],
                    'allowances' => round($result['meal'] + $result['commuting'], 2),
                    'health_contribution' => $result['health_contribution'],
                    'payout' => $result['payout'],
                    'employer_contributions' => $result['employer_contributions'],
                    'monthly_cost' => $result['monthly_cost'],
                    'annual_cost' => $result['annual_cost'],
                ];
            })
            ->values();

        $first = $rows->first();
        $last = $rows->last();
        $steps = $rows->count() - 1;

        return [
            'step' => $step,
            'rows' => $rows,
            'annual_cost_per_step' => $steps > 0 ? round(($last['annual_cost'] - $first['annual_cost']) / $steps, 2) : 0.0,
        ];
    }
}
