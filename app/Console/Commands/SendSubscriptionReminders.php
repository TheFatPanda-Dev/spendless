<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Models\Subscription;
use App\Notifications\SubscriptionEndingNotification;
use Illuminate\Console\Command;
use Throwable;

/**
 * Emails a week and 3 days before a subscription's end date, each once. A missed day
 * (cron down) still catches up: the week reminder goes out any time 4 to 7 days ahead,
 * the 3-day one any time from 3 days ahead to the end date itself.
 */
class SendSubscriptionReminders extends Command
{
    protected $signature = 'subscriptions:send-reminders';

    protected $description = 'Email users whose subscriptions end in a week or in 3 days';

    public function handle(): int
    {
        if (! AppSetting::emailEnabled(AppSetting::EMAIL_SUBSCRIPTION_REMINDERS)) {
            $this->info('Subscription reminders are switched off in the admin panel.');

            return self::SUCCESS;
        }

        $today = now()->startOfDay();
        $sent = 0;

        Subscription::query()
            ->with(['user', 'transaction'])
            ->where('ongoing', false)
            ->whereNotNull('ends_on')
            ->whereNotNull('bank_transaction_id')
            ->whereDate('ends_on', '>=', $today->toDateString())
            ->whereDate('ends_on', '<=', $today->copy()->addDays(7)->toDateString())
            ->where(fn ($query) => $query->whereNull('week_reminder_sent_at')->orWhereNull('three_day_reminder_sent_at'))
            ->each(function (Subscription $subscription) use ($today, &$sent): void {
                if ($subscription->user === null || $subscription->transaction === null) {
                    return;
                }

                $daysLeft = (int) $today->diffInDays($subscription->ends_on->copy()->startOfDay());
                $column = match (true) {
                    $daysLeft <= 3 && $subscription->three_day_reminder_sent_at === null => 'three_day_reminder_sent_at',
                    $daysLeft >= 4 && $subscription->week_reminder_sent_at === null => 'week_reminder_sent_at',
                    default => null,
                };

                if ($column === null) {
                    return;
                }

                try {
                    $subscription->user->notify(new SubscriptionEndingNotification($subscription, $daysLeft));
                } catch (Throwable $exception) {
                    report($exception);

                    return;
                }

                $subscription->forceFill([
                    $column => now(),
                    // Too late for the week reminder once the 3-day one has gone out.
                    'week_reminder_sent_at' => $subscription->week_reminder_sent_at ?? now(),
                ])->save();
                $sent++;
            });

        $this->info(sprintf('Sent %d reminder(s).', $sent));

        return self::SUCCESS;
    }
}
