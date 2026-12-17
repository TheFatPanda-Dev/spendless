<?php

/*
|--------------------------------------------------------------------------
| Salary calculation parameters
|--------------------------------------------------------------------------
|
| Rates and thresholds used by the Salary calculation page. They change every
| year, so each block names the year it is for and where the numbers come from.
|
*/

return [

    'slovenia' => [
        'year' => 2026,
        'currency' => 'EUR',

        /** Employee social security contributions (ZPSV, ZPIZ-2, ZZVZZ, ZSDP-1, ZUTD, ZDOsk-1). */
        'employee_contributions' => [
            'pension' => ['label' => 'Pension and disability insurance', 'rate' => 0.155],
            'health' => ['label' => 'Health insurance', 'rate' => 0.0636],
            'employment' => ['label' => 'Employment insurance', 'rate' => 0.0014],
            'parental' => ['label' => 'Parental care', 'rate' => 0.001],
            'long_term_care' => ['label' => 'Long-term care', 'rate' => 0.01],
        ],

        /** Employer social security contributions on top of the gross salary. */
        'employer_contributions' => [
            'pension' => ['label' => 'Pension and disability insurance', 'rate' => 0.0885],
            'health' => ['label' => 'Health insurance', 'rate' => 0.0656],
            'injury' => ['label' => 'Injuries at work and occupational diseases', 'rate' => 0.0053],
            'employment' => ['label' => 'Employment insurance', 'rate' => 0.0006],
            'parental' => ['label' => 'Parental care', 'rate' => 0.001],
            'long_term_care' => ['label' => 'Long-term care', 'rate' => 0.01],
        ],

        /** Monthly income tax brackets for withholding (1/12 of the annual scale, Ur. l. RS 104/2025). */
        'tax_brackets' => [
            ['from' => 0.00, 'base' => 0.00, 'rate' => 0.16],
            ['from' => 810.12, 'base' => 129.62, 'rate' => 0.26],
            ['from' => 2382.70, 'base' => 538.49, 'rate' => 0.33],
            ['from' => 4765.41, 'base' => 1324.78, 'rate' => 0.39],
            ['from' => 6862.19, 'base' => 2142.50, 'rate' => 0.50],
        ],

        /** Monthly general allowance; the additional part applies to gross pay up to the threshold. */
        'general_allowance' => 462.66,
        'additional_allowance' => ['threshold' => 1480.51, 'constant' => 1736.03, 'factor' => 1.17259],

        /** Monthly allowances for dependent children (1st, 2nd, 3rd, ...) and other dependants. */
        'child_allowances' => [249.65, 271.40, 452.67, 633.94, 815.21],
        'each_further_child_increase' => 181.27,
        'other_dependant_allowance' => 249.65,

        /** Compulsory health contribution (OZP), withheld from net pay; 1 March 2026 to 28 February 2027. */
        'compulsory_health_contribution' => 39.36,

        /** Minimum monthly base for social security contributions; 1 March 2026 to 28 February 2027. */
        'minimum_contribution_base' => 1521.62,

        'minimum_wage' => 1481.88,

        /** Highest daily meal allowance that is free of tax and contributions. */
        'meal_allowance_limit' => 7.96,

        /** Lowest monthly commuting allowance that is always tax-free (1 km or more from home). */
        'commuting_allowance_minimum' => 140.00,

        /** Company car benefit (ZDoh-2, article 43): share of the purchase value per month. */
        'company_car' => [
            'rate' => 0.015,
            'electric_rate' => 0.0075,
            'fuel_increase' => 0.25,
            'short_distance_reduction' => 0.5,
            /** Share of the purchase value counted in each year of use; the last value applies from then on. */
            'value_by_year' => [1.00, 0.85, 0.70, 0.55, 0.45, 0.35, 0.25, 0.15, 0.10],
        ],

        /** Holiday allowance (regres) is free of tax and contributions up to the last known average monthly salary. */
        'average_monthly_salary' => 2711.48,
    ],

    'united_kingdom' => [
        'tax_year' => '2026/27',
        'currency' => 'GBP',
        'region' => 'England, Wales and Northern Ireland',

        'personal_allowance' => 12570,
        /** The personal allowance falls by £1 for every £2 of adjusted net income over this limit. */
        'personal_allowance_taper_from' => 100000,

        'basic_rate_band' => 37700,
        'additional_rate_threshold' => 125140,
        'rates' => ['basic' => 0.20, 'higher' => 0.40, 'additional' => 0.45],

        'trading_allowance' => 1000,

        'class_4' => ['lower_limit' => 12570, 'upper_limit' => 50270, 'main_rate' => 0.06, 'upper_rate' => 0.02],

        /** Class 2 is voluntary since April 2024; worth paying only below the small profits threshold. */
        'class_2' => ['weekly' => 3.65, 'small_profits_threshold' => 7105],

        'student_loans' => [
            'plan_1' => ['label' => 'Plan 1', 'threshold' => 26900, 'rate' => 0.09],
            'plan_2' => ['label' => 'Plan 2', 'threshold' => 29385, 'rate' => 0.09],
            'plan_4' => ['label' => 'Plan 4', 'threshold' => 33795, 'rate' => 0.09],
            'plan_5' => ['label' => 'Plan 5', 'threshold' => 25000, 'rate' => 0.09],
        ],
        'postgraduate_loan' => ['threshold' => 21000, 'rate' => 0.06],

        /** Payments on account are due when the Self Assessment bill is above this amount. */
        'payments_on_account_from' => 1000,
    ],

];
