<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\TransferMatch;
use App\Services\Reports\MonthlySpending;
use App\Services\Transfers\TransferMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The user's answers about transfers between their own accounts: link a suggested
 * pair, say it is not a transfer, or unlink a pair.
 */
class TransferController extends Controller
{
    public function confirm(Request $request, TransferMatch $transferMatch, TransferMatcher $transfers): RedirectResponse
    {
        abort_unless($transferMatch->user_id === $request->user()->id, 403);

        $transfers->confirm($request->user(), $transferMatch);

        return back()->with('success', 'Transfer linked.');
    }

    public function dismiss(Request $request, TransferMatch $transferMatch, TransferMatcher $transfers): RedirectResponse
    {
        abort_unless($transferMatch->user_id === $request->user()->id, 403);

        $transfers->dismiss($transferMatch);

        return back()->with('success', 'Not linked. It won\'t be suggested again.');
    }

    public function unlink(Request $request, BankTransaction $bankTransaction, TransferMatcher $transfers): RedirectResponse
    {
        abort_unless(in_array($bankTransaction->bank_account_id, MonthlySpending::accountIds($request->user()), true), 403);

        $transfers->unlink($request->user(), $bankTransaction);

        return back()->with('success', 'Transfer unlinked.');
    }
}
