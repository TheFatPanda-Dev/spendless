<?php

namespace App\Services\Salary;

/**
 * A Slovenian employee's monthly payslip and what it costs the employer, worked out
 * either forward from a gross salary or backward from the net amount the employee
 * wants to receive.
 *
 * @phpstan-type PayslipInput array{
 *     mode: 'gross'|'net',
 *     amount: float,
 *     health_contribution_from_target: bool,
 *     years_of_service: int,
 *     seniority_rate: float,
 *     children: int,
 *     other_dependants: int,
 *     meal_per_day: float,
 *     working_days: int,
 *     commuting: float,
 *     company_car: bool,
 *     car_value: float,
 *     car_year: int,
 *     car_electric: bool,
 *     car_short_distance: bool,
 *     car_fuel_paid: bool,
 *     holiday_allowance: float,
 * }
 */
class SlovenianPayslipCalculator
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private array $config = [])
    {
        if ($this->config === []) {
            $this->config = config('salary.slovenia');
        }
    }

    /**
     * @param  PayslipInput  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input): array
    {
        $gross = $input['mode'] === 'gross'
            ? round($input['amount'], 2)
            : $this->grossForTarget($input);

        return $this->payslip($gross, $input);
    }

    /**
     * The lowest gross salary, to the cent, whose payslip reaches the target.
     *
     * @param  PayslipInput  $input
     */
    private function grossForTarget(array $input): float
    {
        $target = round($input['amount'], 2);
        $low = 0;
        $high = 100_000_000;

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($this->targetFigure($this->payslip($middle / 100, $input), $input) >= $target) {
                $high = $middle;
            } else {
                $low = $middle + 1;
            }
        }

        return $low / 100;
    }

    /**
     * @param  array<string, mixed>  $payslip
     * @param  PayslipInput  $input
     */
    private function targetFigure(array $payslip, array $input): float
    {
        return $input['health_contribution_from_target'] ? $payslip['net_with_allowances'] : $payslip['payout'];
    }

    /**
     * @param  PayslipInput  $input
     * @return array<string, mixed>
     */
    private function payslip(float $gross, array $input): array
    {
        $config = $this->config;
        $base = round($gross / (1 + $input['years_of_service'] * $input['seniority_rate']), 2);
        $seniority = round($gross - $base, 2);
        $carBenefit = $input['company_car'] ? $this->carBenefit($input) : 0.0;
        $contributionBase = round($gross + $carBenefit, 2);
        $minimumBase = (float) $config['minimum_contribution_base'];
        $shortfall = max(0.0, round($minimumBase - $contributionBase, 2));

        $employeeLines = [];
        foreach ($config['employee_contributions'] as $key => $item) {
            $employeeLines[$key] = ['label' => $item['label'], 'rate' => $item['rate'], 'amount' => round($contributionBase * $item['rate'], 2)];
        }
        $employeeContributions = round(array_sum(array_column($employeeLines, 'amount')), 2);
        $employeeRate = array_sum(array_column($config['employee_contributions'], 'rate'));

        $generalAllowance = $this->generalAllowance($contributionBase);
        $dependantAllowance = $this->dependantAllowance($input['children'], $input['other_dependants']);
        $taxBase = max(0.0, round($contributionBase - $employeeContributions - $generalAllowance - $dependantAllowance, 2));
        $incomeTax = $this->incomeTax($taxBase);

        $net = round($gross - $employeeContributions - $incomeTax, 2);
        $meal = round($input['meal_per_day'] * $input['working_days'], 2);
        $commuting = round($input['commuting'], 2);
        $netWithAllowances = round($net + $meal + $commuting, 2);
        $healthContribution = (float) $config['compulsory_health_contribution'];
        $payout = round($netWithAllowances - $healthContribution, 2);

        $employerBase = max($contributionBase, $minimumBase);
        $employerLines = [];
        foreach ($config['employer_contributions'] as $key => $item) {
            $employerLines[$key] = ['label' => $item['label'], 'rate' => $item['rate'], 'amount' => round($employerBase * $item['rate'], 2)];
        }
        $shortfallContributions = round($shortfall * $employeeRate, 2);
        $employerContributions = round(array_sum(array_column($employerLines, 'amount')) + $shortfallContributions, 2);
        $employerRate = array_sum(array_column($config['employer_contributions'], 'rate'));
        $monthlyCost = round($gross + $employerContributions + $meal + $commuting, 2);

        $holidayAllowance = round($input['holiday_allowance'], 2);
        $winterAllowance = round($config['minimum_wage'] / 2, 2);
        $annualCost = round(12 * $monthlyCost + $holidayAllowance + $winterAllowance, 2);
        $annualPayout = round(12 * $payout + $holidayAllowance + $winterAllowance, 2);

        $sections = [
            [
                'title' => 'Gross salary',
                'tone' => null,
                'lines' => [
                    ['label' => 'Base salary', 'amount' => $base],
                    ['label' => 'Seniority bonus', 'rate' => $input['years_of_service'] * $input['seniority_rate'], 'amount' => $seniority],
                    ['label' => 'Gross salary', 'amount' => $gross, 'total' => true],
                    ...($input['company_car'] ? [
                        ['label' => 'Company car benefit (not paid out)', 'amount' => $carBenefit],
                        ['label' => 'Base for contributions and tax', 'amount' => $contributionBase, 'total' => true],
                    ] : []),
                ],
            ],
            [
                'title' => 'Employee contributions',
                'tone' => 'social',
                'lines' => [
                    ...array_values($employeeLines),
                    ['label' => 'Employee contributions', 'rate' => $employeeRate, 'amount' => $employeeContributions, 'total' => true],
                ],
            ],
            [
                'title' => 'Income tax withheld',
                'tone' => 'tax',
                'lines' => [
                    ['label' => $input['company_car'] ? 'Base for contributions and tax' : 'Gross salary', 'amount' => $contributionBase],
                    ['label' => 'Employee contributions', 'amount' => -$employeeContributions],
                    ['label' => 'General allowance', 'amount' => -$generalAllowance],
                    ...($dependantAllowance > 0 ? [['label' => 'Dependants allowance', 'amount' => -$dependantAllowance]] : []),
                    ['label' => 'Tax base', 'amount' => $taxBase],
                    ['label' => 'Income tax', 'rate' => $this->marginalRate($taxBase), 'amount' => $incomeTax, 'total' => true],
                ],
            ],
            [
                'title' => 'Paid to the employee',
                'tone' => 'you',
                'lines' => [
                    ['label' => 'Net salary', 'amount' => $net],
                    ['label' => sprintf('Meal allowance (%d days)', $input['working_days']), 'amount' => $meal],
                    ['label' => 'Commuting allowance', 'amount' => $commuting],
                    ['label' => 'Net with allowances', 'amount' => $netWithAllowances, 'total' => true],
                    ['label' => 'Compulsory health contribution (OZP)', 'amount' => -$healthContribution],
                    ['label' => 'Paid to your account', 'amount' => $payout, 'total' => true],
                ],
            ],
            [
                'title' => 'Employer cost per month',
                'tone' => 'employer',
                'lines' => [
                    ['label' => 'Gross salary', 'amount' => $gross],
                    ...array_values($employerLines),
                    ...($shortfall > 0 ? [['label' => 'Contributions up to the minimum base', 'rate' => $employeeRate, 'amount' => $shortfallContributions]] : []),
                    ['label' => 'Employer contributions', 'rate' => $employerRate, 'amount' => $employerContributions],
                    ['label' => 'Meal allowance', 'amount' => $meal],
                    ['label' => 'Commuting allowance', 'amount' => $commuting],
                    ['label' => 'Monthly cost', 'amount' => $monthlyCost, 'total' => true],
                ],
            ],
            [
                'title' => 'Per year',
                'tone' => null,
                'lines' => [
                    ['label' => '12 × monthly cost', 'amount' => round(12 * $monthlyCost, 2)],
                    ['label' => 'Holiday allowance (regres)', 'amount' => $holidayAllowance],
                    ['label' => 'Winter allowance', 'amount' => $winterAllowance],
                    ['label' => 'Employer cost per year', 'amount' => $annualCost, 'total' => true],
                    ['label' => 'Paid to the employee per year', 'amount' => $annualPayout, 'total' => true],
                ],
            ],
        ];

        return [
            'currency' => $config['currency'],
            'year' => $config['year'],
            'gross' => $gross,
            'base_salary' => $base,
            'seniority_bonus' => $seniority,
            'car_benefit' => $carBenefit,
            'employee_contributions' => $employeeContributions,
            'tax_base' => $taxBase,
            'income_tax' => $incomeTax,
            'net' => $net,
            'meal' => $meal,
            'commuting' => $commuting,
            'net_with_allowances' => $netWithAllowances,
            'health_contribution' => $healthContribution,
            'payout' => $payout,
            'employer_contributions' => $employerContributions,
            'monthly_cost' => $monthlyCost,
            'holiday_allowance' => $holidayAllowance,
            'holiday_allowance_tax_free_limit' => (float) $config['average_monthly_salary'],
            'winter_allowance' => $winterAllowance,
            'annual_cost' => $annualCost,
            'annual_payout' => $annualPayout,
            'employee_share' => $annualCost > 0 ? round($annualPayout / $annualCost, 4) : 0.0,
            'below_minimum_base' => $shortfall > 0,
            'employee_contribution_lines' => array_values($employeeLines),
            'employer_contribution_lines' => array_values($employerLines),
            'sections' => $sections,
        ];
    }

    /**
     * @param  PayslipInput  $input
     */
    private function carBenefit(array $input): float
    {
        $car = $this->config['company_car'];
        $years = $car['value_by_year'];
        $share = $years[min(max($input['car_year'], 1), count($years)) - 1];
        $value = $input['car_value'] * $share;

        if ($input['car_short_distance']) {
            $value *= $car['short_distance_reduction'];
        }

        $benefit = $value * ($input['car_electric'] ? $car['electric_rate'] : $car['rate']);

        if ($input['car_fuel_paid'] && ! $input['car_electric']) {
            $benefit *= 1 + $car['fuel_increase'];
        }

        return round($benefit, 2);
    }

    private function generalAllowance(float $monthlyGross): float
    {
        $allowance = (float) $this->config['general_allowance'];
        $additional = $this->config['additional_allowance'];

        if ($monthlyGross <= $additional['threshold']) {
            $allowance += max(0.0, $additional['constant'] - $additional['factor'] * $monthlyGross);
        }

        return round($allowance, 2);
    }

    private function dependantAllowance(int $children, int $otherDependants): float
    {
        $steps = $this->config['child_allowances'];
        $total = 0.0;
        $previous = 0.0;

        for ($child = 0; $child < $children; $child++) {
            $previous = $steps[$child] ?? $previous + $this->config['each_further_child_increase'];
            $total += $previous;
        }

        return round($total + $otherDependants * $this->config['other_dependant_allowance'], 2);
    }

    private function incomeTax(float $taxBase): float
    {
        $bracket = $this->bracket($taxBase);

        return round($bracket['base'] + ($taxBase - $bracket['from']) * $bracket['rate'], 2);
    }

    private function marginalRate(float $taxBase): float
    {
        return (float) $this->bracket($taxBase)['rate'];
    }

    /**
     * @return array{from: float, base: float, rate: float}
     */
    private function bracket(float $taxBase): array
    {
        $found = $this->config['tax_brackets'][0];

        foreach ($this->config['tax_brackets'] as $bracket) {
            if ($taxBase > $bracket['from']) {
                $found = $bracket;
            }
        }

        return $found;
    }
}
