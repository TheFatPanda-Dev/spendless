<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalaryCalculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('salary.index'))->assertRedirect(route('login'));
    }

    public function test_the_page_opens_on_slovenia_with_sensible_defaults(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('salary.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('salary/index')
                ->where('country', 'si')
                ->where('slovenia.input.mode', 'net')
                ->where('slovenia.input.amount', 2800)
                ->where('slovenia.result.net_with_allowances', 2800)
                ->where('slovenia.result.payout', 2760.64)
                ->has('slovenia.result.sections', 6)
                ->where('unitedKingdom.input.monthly_income', 5000)
                ->where('unitedKingdom.result.bill', 13888.6)
                ->has('unitedKingdom.parameters.student_loans', 4));
    }

    public function test_the_inputs_come_from_the_query_string(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('salary.index', [
                'country' => 'uk',
                'si' => ['mode' => 'gross', 'amount' => '3000', 'children' => '1', 'company_car' => '1', 'car_value' => '20000'],
                'uk' => ['monthly_income' => '4000', 'student_loan' => 'plan_2', 'first_year' => '0'],
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('country', 'uk')
                ->where('slovenia.input.mode', 'gross')
                ->where('slovenia.input.children', 1)
                ->where('slovenia.input.company_car', true)
                ->where('slovenia.result.gross', 3000)
                ->where('slovenia.result.car_benefit', 375)
                ->where('unitedKingdom.input.student_loan', 'plan_2')
                ->where('unitedKingdom.input.first_year', false)
                ->where('unitedKingdom.result.profit', 48000));
    }

    public function test_invalid_input_goes_back_to_the_clean_page_with_errors(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('salary.index', ['country' => 'de', 'si' => ['working_days' => '40']]))
            ->assertRedirect(route('salary.index'))
            ->assertSessionHasErrors(['country', 'si.working_days']);
    }
}
