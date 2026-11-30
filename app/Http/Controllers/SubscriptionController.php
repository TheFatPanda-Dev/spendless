<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Expenses under the Subscriptions category, one entry per payee, with the start and
 * end dates the user keeps for each.
 */
class SubscriptionController extends Controller
{
    public function index(Request $request, Subscriptions $subscriptions): Response
    {
        return Inertia::render('subscriptions/index', [
            'subscriptions' => $subscriptions->forUser($request->user()),
            'categoryName' => Subscriptions::CATEGORY_NAME,
        ]);
    }

    public function update(Request $request, Subscriptions $subscriptions): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'ongoing' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        abort_unless($subscriptions->exists($user, $validated['key']), 404);

        $firstPaidOn = $subscriptions->firstPaidOn($user, $validated['key']);

        Subscription::query()->updateOrCreate(
            ['user_id' => $user->id, 'key' => $validated['key']],
            [
                // The first payment is the default: keep it unset so it follows the payments.
                'starts_on' => $validated['starts_on'] === $firstPaidOn ? null : $validated['starts_on'],
                'ends_on' => $validated['ends_on'] ?? null,
                // An end date wins: a subscription can't be both ongoing and ending.
                'ongoing' => ($validated['ends_on'] ?? null) === null && ($validated['ongoing'] ?? false),
            ],
        );

        return back()->with('success', 'Subscription saved.');
    }
}
