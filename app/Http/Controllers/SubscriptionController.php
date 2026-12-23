<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\Subscription;
use App\Services\Subscriptions\Subscriptions;
use App\Support\Localization\DateFormatOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every expense under the Subscriptions category, each with the start and end dates
 * the user keeps for it.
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

    public function update(Request $request, BankTransaction $bankTransaction, Subscriptions $subscriptions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($subscriptions->isSubscription($user, $bankTransaction), 404);

        $validated = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'ongoing' => ['sometimes', 'boolean'],
        ], [
            'date_format' => DateFormatOptions::validationMessage($user),
        ]);

        $endsOn = $validated['ends_on'] ?? null;
        $subscription = Subscription::query()->firstOrNew(['bank_transaction_id' => $bankTransaction->id], ['user_id' => $user->id]);

        // A new end date deserves its own reminders.
        if ($subscription->ends_on?->toDateString() !== $endsOn) {
            $subscription->week_reminder_sent_at = null;
            $subscription->three_day_reminder_sent_at = null;
        }

        $subscription->fill([
            // The payment day is the default: keep it unset so it follows the payment.
            'starts_on' => $validated['starts_on'] === $bankTransaction->date->toDateString() ? null : $validated['starts_on'],
            'ends_on' => $endsOn,
            // An end date wins: a subscription can't be both ongoing and ending.
            'ongoing' => $endsOn === null && ($validated['ongoing'] ?? false),
        ])->save();

        return back()->with('success', 'Subscription saved.');
    }
}
