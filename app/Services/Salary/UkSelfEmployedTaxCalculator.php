<?php

namespace App\Services\Salary;

/**
 * A sole trader's Self Assessment bill for one UK tax year (England, Wales and Northern
 * Ireland), worked out from monthly income: income tax, Class 4 and voluntary Class 2
 * National Insurance, student loan repayments and the payments on account that follow.
 *
 * @phpstan-type TaxInput array{
 *     monthly_income: float,
 *     monthly_expenses: float,
 *     use_trading_allowance: bool,
 *     pension_contributions: float,
 *     student_loan: 'none'|'plan_1'|'plan_2'|'plan_4'|'plan_5',
 *     postgraduate_loan: bool,
 *     voluntary_class_2: bool,
 *     first_year: bool,
 * }
 */
class UkSelfEmployedTaxCalculator
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private array $config = [])
    {
        if ($this->config === []) {
            $this->config = config('salary.united_kingdom');
        }
    }

    /**
     * @param  TaxInput  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input): array
    {
        $config = $this->config;
        $income = round(12 * $input['monthly_income'], 2);
        $expenses = round(12 * $input['monthly_expenses'], 2);
        $deduction = $input['use_trading_allowance'] ? min((float) $config['trading_allowance'], $income) : min($expenses, $income);
        $profit = round(max(0.0, $income - $deduction), 2);

        $pension = round(max(0.0, $input['pension_contributions']), 2);
        $adjustedNetIncome = max(0.0, $profit - $pension);
        $taper = floor(max(0.0, $adjustedNetIncome - $config['personal_allowance_taper_from']) / 2);
        $personalAllowance = max(0.0, $config['personal_allowance'] - $taper);
        $taxable = max(0.0, $profit - $personalAllowance);

        $basicBand = $config['basic_rate_band'] + $pension;
        $additionalThreshold = $config['additional_rate_threshold'] + $pension;
        $inBasic = min($taxable, $basicBand);
        $inHigher = min(max(0.0, $taxable - $basicBand), max(0.0, $additionalThreshold - $basicBand));
        $inAdditional = max(0.0, $taxable - max($basicBand, $additionalThreshold));
        $rates = $config['rates'];
        $basicTax = round($inBasic * $rates['basic'], 2);
        $higherTax = round($inHigher * $rates['higher'], 2);
        $additionalTax = round($inAdditional * $rates['additional'], 2);
        $incomeTax = round($basicTax + $higherTax + $additionalTax, 2);

        $class4 = $config['class_4'];
        $class4Main = round(min(max(0.0, $profit - $class4['lower_limit']), $class4['upper_limit'] - $class4['lower_limit']) * $class4['main_rate'], 2);
        $class4Upper = round(max(0.0, $profit - $class4['upper_limit']) * $class4['upper_rate'], 2);
        $class4Total = round($class4Main + $class4Upper, 2);
        $class2Applies = $input['voluntary_class_2'] && $profit < $config['class_2']['small_profits_threshold'];
        $class2 = $class2Applies ? round(52 * $config['class_2']['weekly'], 2) : 0.0;

        $studentLoanLines = [];
        if ($input['student_loan'] !== 'none') {
            $plan = $config['student_loans'][$input['student_loan']];
            $studentLoanLines[] = [
                'label' => sprintf('%s (%s%% over %s)', $plan['label'], $plan['rate'] * 100, number_format($plan['threshold'])),
                'rate' => $plan['rate'],
                'amount' => floor(max(0.0, $profit - $plan['threshold']) * $plan['rate']),
            ];
        }
        if ($input['postgraduate_loan']) {
            $postgraduate = $config['postgraduate_loan'];
            $studentLoanLines[] = [
                'label' => sprintf('Postgraduate loan (%s%% over %s)', $postgraduate['rate'] * 100, number_format($postgraduate['threshold'])),
                'rate' => $postgraduate['rate'],
                'amount' => floor(max(0.0, $profit - $postgraduate['threshold']) * $postgraduate['rate']),
            ];
        }
        $studentLoans = round(array_sum(array_column($studentLoanLines, 'amount')), 2);

        $taxAndClass4 = round($incomeTax + $class4Total, 2);
        $bill = round($taxAndClass4 + $class2 + $studentLoans, 2);
        $paymentOnAccount = $taxAndClass4 > $config['payments_on_account_from'] ? round($taxAndClass4 / 2, 2) : 0.0;
        $balancing = $input['first_year'] ? $bill : round($class2 + $studentLoans, 2);
        $dueJanuary = round($balancing + $paymentOnAccount, 2);
        $takeHome = round($profit - $bill, 2);
        [$startYear] = explode('/', $config['tax_year']);
        $januaryYear = (int) $startYear + 2;

        $sections = [
            [
                'title' => 'Profit',
                'tone' => null,
                'lines' => [
                    ['label' => 'Income (12 × monthly)', 'amount' => $income],
                    ['label' => $input['use_trading_allowance'] ? 'Trading allowance' : 'Allowable expenses', 'amount' => -$deduction],
                    ['label' => 'Taxable profit', 'amount' => $profit, 'total' => true],
                ],
            ],
            [
                'title' => 'Income tax',
                'tone' => 'tax',
                'lines' => [
                    ['label' => 'Taxable profit', 'amount' => $profit],
                    ['label' => 'Personal allowance', 'amount' => -$personalAllowance],
                    ['label' => 'Taxable income', 'amount' => $taxable],
                    ...($pension > 0 ? [['label' => 'Basic rate band extended by pension contributions', 'amount' => $pension, 'muted' => true]] : []),
                    ['label' => sprintf('Basic rate on %s', number_format($inBasic, 2)), 'rate' => $rates['basic'], 'amount' => $basicTax],
                    ...($inHigher > 0 ? [['label' => sprintf('Higher rate on %s', number_format($inHigher, 2)), 'rate' => $rates['higher'], 'amount' => $higherTax]] : []),
                    ...($inAdditional > 0 ? [['label' => sprintf('Additional rate on %s', number_format($inAdditional, 2)), 'rate' => $rates['additional'], 'amount' => $additionalTax]] : []),
                    ['label' => 'Income tax', 'amount' => $incomeTax, 'total' => true],
                ],
            ],
            [
                'title' => 'National Insurance',
                'tone' => 'social',
                'lines' => [
                    ['label' => 'Class 4 on profits between the limits', 'rate' => $class4['main_rate'], 'amount' => $class4Main],
                    ['label' => 'Class 4 on profits over the upper limit', 'rate' => $class4['upper_rate'], 'amount' => $class4Upper],
                    ...($class2Applies ? [['label' => 'Voluntary Class 2 (52 weeks)', 'amount' => $class2]] : []),
                    ['label' => 'National Insurance', 'amount' => round($class4Total + $class2, 2), 'total' => true],
                ],
            ],
            ...($studentLoanLines !== [] ? [[
                'title' => 'Student loan repayments',
                'tone' => 'other',
                'lines' => [
                    ...$studentLoanLines,
                    ['label' => 'Student loan repayments', 'amount' => $studentLoans, 'total' => true],
                ],
            ]] : []),
            [
                'title' => 'Self Assessment',
                'tone' => null,
                'lines' => [
                    ['label' => sprintf('Bill for %s', $config['tax_year']), 'amount' => $bill, 'total' => true],
                    ['label' => 'Each payment on account for the next year', 'amount' => $paymentOnAccount],
                    ['label' => 'Due by', 'date' => sprintf('%d-01-31', $januaryYear), 'amount' => $dueJanuary, 'total' => true],
                    ['label' => 'Due by', 'date' => sprintf('%d-07-31', $januaryYear), 'amount' => $paymentOnAccount],
                ],
            ],
            [
                'title' => 'Per month',
                'tone' => 'you',
                'lines' => [
                    ['label' => 'Set aside for tax', 'amount' => round($bill / 12, 2)],
                    ['label' => 'Left after tax', 'amount' => round($takeHome / 12, 2), 'total' => true],
                ],
            ],
        ];

        return [
            'currency' => $config['currency'],
            'tax_year' => $config['tax_year'],
            'region' => $config['region'],
            'income' => $income,
            'deduction' => $deduction,
            'profit' => $profit,
            'personal_allowance' => $personalAllowance,
            'taxable_income' => $taxable,
            'income_tax' => $incomeTax,
            'class_4' => $class4Total,
            'class_2' => $class2,
            'student_loans' => $studentLoans,
            'bill' => $bill,
            'payment_on_account' => $paymentOnAccount,
            'due_january' => $dueJanuary,
            'due_january_year' => $januaryYear,
            'take_home' => $takeHome,
            'monthly_set_aside' => round($bill / 12, 2),
            'monthly_take_home' => round($takeHome / 12, 2),
            'effective_rate' => $profit > 0 ? round($bill / $profit, 4) : 0.0,
            'class_2_treated_as_paid' => $profit >= $config['class_2']['small_profits_threshold'],
            'sections' => $sections,
        ];
    }
}
