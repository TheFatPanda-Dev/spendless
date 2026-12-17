<?php

namespace App\Services\Salary;

/**
 * The same yearly income taxed two ways: as a Slovenian employee's gross salary and as a
 * UK sole trader's profit, converted to pounds at the given rate.
 */
class CountryComparison
{
    public function __construct(
        private SlovenianPayslipCalculator $slovenia,
        private UkSelfEmployedTaxCalculator $unitedKingdom,
    ) {}

    /**
     * @param  array<string, mixed>  $sloveniaInput
     * @param  array<string, mixed>  $unitedKingdomInput
     * @return array<string, mixed>
     */
    public function compare(float $annualIncome, float $eurPerGbp, array $sloveniaInput, array $unitedKingdomInput): array
    {
        $payslip = $this->slovenia->calculate([
            ...$sloveniaInput,
            'mode' => 'gross',
            'amount' => round($annualIncome / 12, 2),
            'meal_per_day' => 0.0,
            'commuting' => 0.0,
            'company_car' => false,
        ]);

        $contributions = round(12 * $payslip['employee_contributions'], 2);
        $incomeTax = round(12 * $payslip['income_tax'], 2);
        $health = round(12 * $payslip['health_contribution'], 2);
        $sloveniaKept = round(12 * $payslip['gross'] - $contributions - $incomeTax - $health, 2);

        $incomeInPounds = $eurPerGbp > 0 ? round($annualIncome / $eurPerGbp, 2) : 0.0;
        $bill = $this->unitedKingdom->calculate([
            ...$unitedKingdomInput,
            'monthly_income' => round($incomeInPounds / 12, 2),
            'monthly_expenses' => 0.0,
            'use_trading_allowance' => false,
        ]);
        $unitedKingdomKeptInEuros = round($bill['take_home'] * $eurPerGbp, 2);
        $nationalInsurance = round($bill['class_4'] + $bill['class_2'], 2);

        return [
            'annual_income' => round($annualIncome, 2),
            'eur_per_gbp' => $eurPerGbp,
            'income_in_pounds' => $bill['income'],
            'slovenia' => [
                'currency' => 'EUR',
                'gross' => round(12 * $payslip['gross'], 2),
                'kept' => $sloveniaKept,
                'kept_monthly' => round($sloveniaKept / 12, 2),
                'kept_in_euros' => $sloveniaKept,
                'taken_share' => $annualIncome > 0 ? round(($contributions + $incomeTax + $health) / (12 * $payslip['gross']), 4) : 0.0,
                'parts' => [
                    ['key' => 'contributions', 'label' => 'Social contributions', 'amount' => $contributions],
                    ['key' => 'income_tax', 'label' => 'Income tax', 'amount' => $incomeTax],
                    ['key' => 'health', 'label' => 'Health contribution (OZP)', 'amount' => $health],
                ],
            ],
            'united_kingdom' => [
                'currency' => 'GBP',
                'gross' => $bill['profit'],
                'kept' => $bill['take_home'],
                'kept_monthly' => $bill['monthly_take_home'],
                'kept_in_euros' => $unitedKingdomKeptInEuros,
                'taken_share' => $bill['effective_rate'],
                'due_january' => $bill['due_january'],
                'due_january_year' => $bill['due_january_year'],
                'parts' => array_values(array_filter([
                    ['key' => 'income_tax', 'label' => 'Income tax', 'amount' => $bill['income_tax']],
                    ['key' => 'national_insurance', 'label' => 'National Insurance', 'amount' => $nationalInsurance],
                    $bill['student_loans'] > 0 ? ['key' => 'student_loans', 'label' => 'Student loan repayments', 'amount' => $bill['student_loans']] : null,
                ])),
            ],
            'difference' => round($unitedKingdomKeptInEuros - $sloveniaKept, 2),
        ];
    }
}
