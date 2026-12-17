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
                ->has('unitedKingdom.parameters.student_loans', 4)
                ->where('slovenia.offers.step', 100)
                ->has('slovenia.offers.rows', 5)
                ->where('slovenia.offers.rows.2.amount', 2800)
                ->where('slovenia.offers.rows.2.current', true)
                ->where('slovenia.offers.rows.2.payout', 2760.64)
                ->where('comparison.input.annual_income', 60000)
                ->where('comparison.result.slovenia.gross', 60000)
                ->has('comparison.result.united_kingdom.parts', 2));
    }

    public function test_the_comparison_and_offers_follow_their_own_inputs(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('salary.index', [
                'country' => 'compare',
                'si' => ['amount' => '100', 'offer_step' => '50'],
                'compare' => ['annual_income' => '80000'],
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('country', 'compare')
                ->where('slovenia.offers.step', 50)
                ->has('slovenia.offers.rows', 4)
                ->where('comparison.result.annual_income', 80000));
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
            ->get(route('salary.index', ['country' => 'de', 'si' => ['working_days' => '40', 'offer_step' => '75']]))
            ->assertRedirect(route('salary.index'))
            ->assertSessionHasErrors(['country', 'si.working_days', 'si.offer_step']);
    }
}
