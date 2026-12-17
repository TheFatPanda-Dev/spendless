<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalaryCalculationRequest;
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
    ): Response {
        $sloveniaInput = $request->slovenia();
        $unitedKingdomInput = $request->unitedKingdom();
        $sloveniaConfig = config('salary.slovenia');
        $unitedKingdomConfig = config('salary.united_kingdom');

        return Inertia::render('salary/index', [
            'country' => $request->country(),
            'slovenia' => [
                'input' => $sloveniaInput,
                'result' => $slovenia->calculate([
                    ...$sloveniaInput,
                    'seniority_rate' => $sloveniaInput['seniority_percent'] / 100,
                ]),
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
        ]);
    }
}
