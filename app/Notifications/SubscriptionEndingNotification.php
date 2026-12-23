<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Services\Subscriptions\Subscriptions;
use App\Support\Localization\DateFormatOptions;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

class SubscriptionEndingNotification extends Notification
{
    use Queueable;

    public function __construct(public Subscription $subscription, public int $daysLeft) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $logoPath = public_path('images/spendless_logo.png');
        $logoCid = 'spendless-logo';
        $defaultLogoUrl = rtrim((string) config('app.url'), '/').'/images/spendless_logo.png';
        $logoSrc = is_file($logoPath) ? 'cid:'.$logoCid : $defaultLogoUrl;
        $transaction = $this->subscription->transaction;
        $name = Subscriptions::label($transaction);
        $when = match ($this->daysLeft) {
            0 => 'today',
            1 => 'tomorrow',
            default => sprintf('in %d days', $this->daysLeft),
        };

        $message = (new MailMessage)
            ->subject(sprintf('Your %s subscription ends %s', $name, $when))
            ->view('emails.subscription-ending', [
                'logoSrc' => $logoSrc,
                'name' => $name,
                'detail' => $transaction->description ?: null,
                'when' => $when,
                'endsOn' => DateFormatOptions::format($this->subscription->ends_on, $this->subscription->user),
                'subscriptionsUrl' => route('subscriptions.index'),
            ]);

        if (is_file($logoPath)) {
            $message->withSymfonyMessage(function (Email $email) use ($logoCid, $logoPath): void {
                $email->embedFromPath($logoPath, $logoCid, 'image/png');
            });
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription_ending',
            'subscription_id' => $this->subscription->id,
            'days_left' => $this->daysLeft,
        ];
    }
}
