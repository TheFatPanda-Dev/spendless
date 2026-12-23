<?php

namespace App\Http\Controllers;

use App\Jobs\SyncEnableBankingConnectionJob;
use App\Jobs\SyncIbkrConnectionJob;
use App\Jobs\SyncPlaidConnectionJob;
use App\Models\BankConnection;
use App\Services\Banking\BankActivityLogger;
use App\Services\EnableBanking\PsuHeaders;
use App\Services\EnableBanking\SyncBudget;
use App\Services\Plaid\PlaidUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Sync all" / "Sync now". The user is present, so the bank is told so via PSU headers.
 * Some banks still count these against their 4 refreshes a day, so an Enable Banking
 * connection whose daily allowance is used up is not synced (see SyncBudget).
 */
class WalletBankConnectionController extends Controller
{
    /** Ignore repeated clicks: a connection synced this recently is skipped. */
    private const COOLDOWN_SECONDS = 60;

    public function refreshAll(Request $request, BankActivityLogger $activityLogger): JsonResponse
    {
        $connections = $request->user()
            ->bankConnections()
            ->whereIn('provider', BankConnection::SYNCED_PROVIDERS)
            ->whereIn('status', [BankConnection::STATUS_CONNECTED, BankConnection::STATUS_SYNC_FAILED])
            ->get();

        $queued = $connections->filter(fn (BankConnection $connection): bool => $this->queueSync($request, $connection));
        $limited = $connections->filter(fn (BankConnection $connection): bool => $this->dailyLimitReached($connection));

        $activityLogger->log($request->user(), 'sync_all_requested', ['connections' => $queued->count()]);

        return response()->json([
            'queued' => $queued->count(),
            'message' => match (true) {
                $queued->isEmpty() && $limited->isNotEmpty() => $this->dailyLimitMessage($limited->first()),
                $queued->isEmpty() => 'Everything is already up to date.',
                default => 'Syncing your banks…',
            },
        ]);
    }

    public function refreshConnection(Request $request, BankConnection $bankConnection): JsonResponse
    {
        Gate::authorize('update', $bankConnection);

        abort_unless(
            in_array($bankConnection->provider, BankConnection::SYNCED_PROVIDERS, true)
                && in_array($bankConnection->status, [BankConnection::STATUS_CONNECTED, BankConnection::STATUS_SYNC_FAILED], true),
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );

        $queued = $this->queueSync($request, $bankConnection);

        return response()->json([
            'queued' => $queued ? 1 : 0,
            'message' => match (true) {
                $queued => 'Syncing…',
                $this->dailyLimitReached($bankConnection) => $this->dailyLimitMessage($bankConnection),
                $bankConnection->provider === BankConnection::PROVIDER_PLAID && PlaidUsage::exhausted(userPresent: true) => "Plaid's free allowance is used up, so this bank can't sync.",
                $bankConnection->provider === BankConnection::PROVIDER_PLAID => sprintf(
                    'To save Plaid calls, a UK bank syncs at most once every %d minutes.',
                    $this->plaidCooldownMinutes(),
                ),
                default => 'This bank was synced a moment ago.',
            },
        ]);
    }

    private function queueSync(Request $request, BankConnection $connection): bool
    {
        $isPlaid = $connection->provider === BankConnection::PROVIDER_PLAID;
        $cooldown = $isPlaid ? $this->plaidCooldownMinutes() * 60 : self::COOLDOWN_SECONDS;

        if ($connection->last_synced_at?->isAfter(now()->subSeconds($cooldown))) {
            return false;
        }

        if ($this->dailyLimitReached($connection)) {
            return false;
        }

        // Each Plaid sync costs calls from the free allowance.
        if ($isPlaid && PlaidUsage::exhausted(userPresent: true)) {
            return false;
        }

        $connection->forceFill(['status' => BankConnection::STATUS_SYNCING])->save();

        if ($isPlaid) {
            SyncPlaidConnectionJob::dispatchAfterResponse($connection->id, 'manual');

            return true;
        }

        if ($connection->provider === BankConnection::PROVIDER_IBKR) {
            SyncIbkrConnectionJob::dispatchAfterResponse($connection->id, 'manual');

            return true;
        }

        SyncEnableBankingConnectionJob::dispatchAfterResponse(
            $connection->id,
            'manual',
            PsuHeaders::fromRequest($request, Arr::wrap(Arr::get($connection->metadata, 'required_psu_headers', []))),
        );

        return true;
    }

    private function dailyLimitReached(BankConnection $connection): bool
    {
        return $connection->provider === BankConnection::PROVIDER_ENABLE_BANKING
            && SyncBudget::exhausted($connection);
    }

    private function dailyLimitMessage(BankConnection $connection): string
    {
        return sprintf(
            '%s allows %d syncs a day and today\'s are used. Next sync %s.',
            $connection->institution_name ?: 'This bank',
            SyncBudget::dailyLimit(),
            SyncBudget::describeTime(SyncBudget::nextSyncAt($connection), $connection->user),
        );
    }

    private function plaidCooldownMinutes(): int
    {
        return max(1, (int) config('services.plaid.manual_sync_cooldown_minutes', 60));
    }
}
