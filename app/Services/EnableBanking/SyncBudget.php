<?php

namespace App\Services\EnableBanking;

use App\Models\BankConnection;
use App\Models\User;
use App\Support\Localization\DateFormatOptions;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Some banks (e.g. Delavska Hranilnica) allow only 4 refreshes a day per account and count
 * every request, including "Sync now" with the account holder present. Going over makes
 * the bank answer with a rate-limit error, so SpendLess counts every sync it starts (any
 * trigger) and never starts more than the daily limit.
 *
 * Banks don't say whether "a day" is their local day or UTC, so a sync counts towards
 * both: the window starts at whichever midnight (Ljubljana or UTC) came first.
 */
final class SyncBudget
{
    private const DEFAULT_DAILY_LIMIT = 4;

    /** A scheduled slot is skipped when the bank was synced this recently (e.g. by "Sync now"). */
    public const RECENT_SYNC_MINUTES = 120;

    public static function dailyLimit(): int
    {
        $limit = (int) config('services.enable_banking.daily_sync_limit', self::DEFAULT_DAILY_LIMIT);

        return $limit > 0 ? $limit : self::DEFAULT_DAILY_LIMIT;
    }

    /**
     * Start of the current counting window: the earlier of today's local and UTC midnight.
     */
    public static function windowStart(?CarbonInterface $at = null): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at ?? now());
        $localMidnight = $at->setTimezone(SyncSchedule::timezone())->startOfDay();
        $utcMidnight = $at->setTimezone('UTC')->startOfDay();

        return $localMidnight->lessThan($utcMidnight) ? $localMidnight : $utcMidnight;
    }

    public static function used(BankConnection $connection, ?CarbonInterface $at = null): int
    {
        return $connection->syncRuns()
            ->where('started_at', '>=', self::windowStart($at))
            ->count();
    }

    public static function remaining(BankConnection $connection, ?CarbonInterface $at = null): int
    {
        return max(0, self::dailyLimit() - self::used($connection, $at));
    }

    public static function exhausted(BankConnection $connection, ?CarbonInterface $at = null): bool
    {
        return self::remaining($connection, $at) === 0;
    }

    public static function syncedRecently(BankConnection $connection, ?CarbonInterface $at = null): bool
    {
        $at = CarbonImmutable::instance($at ?? now());

        return $connection->syncRuns()
            ->where('started_at', '>', $at->subMinutes(self::RECENT_SYNC_MINUTES))
            ->exists();
    }

    /**
     * The first sync slot in a new counting window, for when the bank itself says today's
     * allowance is used up.
     */
    public static function nextSlotAfterReset(?CarbonInterface $at = null): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at ?? now());
        $currentWindow = self::windowStart($at);
        $slot = SyncSchedule::nextSlot($at);

        // A day or two of slots at most; the cap only guards against a bad config.
        for ($i = 0; $i < 100 && self::windowStart($slot)->lessThanOrEqualTo($currentWindow); $i++) {
            $slot = SyncSchedule::nextSlot($slot);
        }

        return $slot;
    }

    /**
     * The first sync slot at which the connection still has syncs left.
     */
    public static function nextSyncAt(BankConnection $connection, ?CarbonInterface $at = null): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at ?? now());
        $slot = SyncSchedule::nextSlot($at);

        for ($i = 0; $i < 100 && self::exhausted($connection, $slot); $i++) {
            $slot = SyncSchedule::nextSlot($slot);
        }

        return $slot;
    }

    /**
     * e.g. "today at 15:00", "tomorrow at 07:00" or "on 12/25/2026 at 07:00", in the
     * bank-sync timezone and the user's date format.
     */
    public static function describeTime(CarbonInterface $time, ?User $user, ?CarbonInterface $at = null): string
    {
        $timezone = SyncSchedule::timezone();
        $local = CarbonImmutable::instance($time)->setTimezone($timezone);
        $today = CarbonImmutable::instance($at ?? now())->setTimezone($timezone)->startOfDay();

        $day = match (true) {
            $local->isSameDay($today) => 'today',
            $local->isSameDay($today->addDay()) => 'tomorrow',
            default => 'on '.DateFormatOptions::format($local, $user),
        };

        return sprintf('%s at %s', $day, $local->format('H:i'));
    }
}
