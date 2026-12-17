<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalaryCalculationRequest extends FormRequest
{
    /**
     * Send invalid input back to the clean page instead of to the same query string.
     *
     * @var string
     */
    protected $redirectRoute = 'salary.index';

    /**
     * @var array<string, mixed>
     */
    public const SLOVENIA_DEFAULTS = [
        'mode' => 'net',
        'amount' => 2800.0,
        'health_contribution_from_target' => true,
        'years_of_service' => 5,
        'seniority_percent' => 0.5,
        'children' => 0,
        'other_dependants' => 0,
        'meal_per_day' => 7.96,
        'working_days' => 21,
        'commuting' => 140.0,
        'company_car' => false,
        'car_value' => 25000.0,
        'car_year' => 1,
        'car_electric' => false,
        'car_short_distance' => false,
        'car_fuel_paid' => true,
        'holiday_allowance' => 1481.88,
        'offer_step' => 100,
    ];

    /**
     * @var array<string, mixed>
     */
    public const COMPARISON_DEFAULTS = [
        'annual_income' => 60000.0,
    ];

    /**
     * @var array<string, mixed>
     */
    public const UNITED_KINGDOM_DEFAULTS = [
        'monthly_income' => 5000.0,
        'monthly_expenses' => 0.0,
        'use_trading_allowance' => false,
        'pension_contributions' => 0.0,
        'student_loan' => 'none',
        'postgraduate_loan' => false,
        'voluntary_class_2' => false,
        'first_year' => true,
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'country' => ['nullable', Rule::in(['si', 'uk', 'compare'])],
            'compare' => ['nullable', 'array'],
            'compare.annual_income' => ['nullable', 'numeric', 'between:0,10000000'],
            'si.offer_step' => ['nullable', 'integer', Rule::in([50, 100, 250, 500])],
            'si' => ['nullable', 'array'],
            'si.mode' => ['nullable', Rule::in(['gross', 'net'])],
            'si.amount' => ['nullable', 'numeric', 'between:0,1000000'],
            'si.health_contribution_from_target' => ['nullable', 'boolean'],
            'si.years_of_service' => ['nullable', 'integer', 'between:0,50'],
            'si.seniority_percent' => ['nullable', 'numeric', 'between:0,5'],
            'si.children' => ['nullable', 'integer', 'between:0,10'],
            'si.other_dependants' => ['nullable', 'integer', 'between:0,10'],
            'si.meal_per_day' => ['nullable', 'numeric', 'between:0,50'],
            'si.working_days' => ['nullable', 'integer', 'between:0,23'],
            'si.commuting' => ['nullable', 'numeric', 'between:0,5000'],
            'si.company_car' => ['nullable', 'boolean'],
            'si.car_value' => ['nullable', 'numeric', 'between:0,1000000'],
            'si.car_year' => ['nullable', 'integer', 'between:1,30'],
            'si.car_electric' => ['nullable', 'boolean'],
            'si.car_short_distance' => ['nullable', 'boolean'],
            'si.car_fuel_paid' => ['nullable', 'boolean'],
            'si.holiday_allowance' => ['nullable', 'numeric', 'between:0,100000'],
            'uk' => ['nullable', 'array'],
            'uk.monthly_income' => ['nullable', 'numeric', 'between:0,1000000'],
            'uk.monthly_expenses' => ['nullable', 'numeric', 'between:0,1000000'],
            'uk.use_trading_allowance' => ['nullable', 'boolean'],
            'uk.pension_contributions' => ['nullable', 'numeric', 'between:0,1000000'],
            'uk.student_loan' => ['nullable', Rule::in(['none', 'plan_1', 'plan_2', 'plan_4', 'plan_5'])],
            'uk.postgraduate_loan' => ['nullable', 'boolean'],
            'uk.voluntary_class_2' => ['nullable', 'boolean'],
            'uk.first_year' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'si.amount.between' => 'Enter an amount between 0 and 1,000,000.',
            'si.working_days.between' => 'A month has at most 23 working days.',
            'uk.monthly_income.between' => 'Enter monthly income between 0 and 1,000,000.',
        ];
    }

    public function country(): string
    {
        return $this->validated('country') ?? 'si';
    }

    /**
     * The Slovenian inputs with defaults filled in and types fixed.
     *
     * @return array<string, mixed>
     */
    public function slovenia(): array
    {
        return $this->withDefaults($this->validated('si') ?? [], self::SLOVENIA_DEFAULTS);
    }

    /**
     * The UK inputs with defaults filled in and types fixed.
     *
     * @return array<string, mixed>
     */
    public function unitedKingdom(): array
    {
        return $this->withDefaults($this->validated('uk') ?? [], self::UNITED_KINGDOM_DEFAULTS);
    }

    /**
     * The comparison inputs with defaults filled in.
     *
     * @return array<string, mixed>
     */
    public function comparison(): array
    {
        return $this->withDefaults($this->validated('compare') ?? [], self::COMPARISON_DEFAULTS);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function withDefaults(array $values, array $defaults): array
    {
        $merged = [];

        foreach ($defaults as $key => $default) {
            $value = $values[$key] ?? null;

            $merged[$key] = match (true) {
                $value === null => $default,
                is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                is_int($default) => (int) $value,
                is_float($default) => (float) $value,
                default => (string) $value,
            };
        }

        return $merged;
    }
}
