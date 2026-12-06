<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Release B: a reminder 3 and 7 days after a subscription ended, sent only while the
 * restaurant has not renewed. The button opens the Subscription page, where the
 * manager renews and pays through Paymob.
 */
class SubscriptionRenewReminder extends Notification
{
    use Queueable;

    public function __construct(protected Subscription $subscription, protected int $daysAfter)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subscription = $this->subscription->loadMissing(['restaurant', 'plan']);
        $restaurantName = $subscription->restaurant->name_en ?? 'your restaurant';
        $frontend = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');

        return (new MailMessage)
            ->subject($restaurantName . ' is still hidden from guests - renew your Venyo subscription')
            ->view('emails.owner-subscription-suspended', [
                'restaurantName' => $restaurantName,
                'rows'           => array_filter([
                    'Restaurant' => e($restaurantName),
                    'Plan'       => $subscription->plan->name ?? null,
                    'Ended on'   => $subscription->expires_at?->format('l, d F Y'),
                    'Status'     => 'Ended ' . $this->daysAfter . ' days ago, not renewed',
                ], fn($v) => $v !== null && $v !== ''),
                'renewUrl'       => $frontend . '/restaurant/subscription.html',
                'introText'      => 'The subscription for ' . e($restaurantName) . ' ended ' . $this->daysAfter
                    . ' days ago and has not been renewed, so the listing is still hidden from guests.',
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription.renew_reminder',
            'subscription_id' => $this->subscription->id,
            'message' => 'Your subscription ended ' . $this->daysAfter . ' days ago. Your restaurant is hidden from guests. Renew to bring it back.',
            'created_at' => now()->toIso8601String(),
        ];
    }
}
