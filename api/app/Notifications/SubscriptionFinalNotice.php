<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent on the day the subscription runs out and the listing goes offline.
 */
class SubscriptionFinalNotice extends Notification
{
    use Queueable;

    protected Subscription $subscription;

    public function __construct(Subscription $subscription)
    {
        $this->subscription = $subscription;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subscription = $this->subscription->loadMissing(['restaurant', 'plan']);
        $restaurantName = $subscription->restaurant->name_en ?? 'your restaurant';
        $frontend = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');

        return (new MailMessage)
            ->subject('Your subscription ended - ' . $restaurantName . ' is now hidden from guests')
            ->view('emails.owner-subscription-suspended', [
                'restaurantName' => $restaurantName,
                'rows'           => array_filter([
                    'Restaurant' => e($restaurantName),
                    'Plan'       => $subscription->plan->name ?? null,
                    'Ended on'   => $subscription->expires_at?->format('l, d F Y'),
                    'Status'     => 'Expired',
                ], fn($v) => $v !== null && $v !== ''),
                'renewUrl'       => $frontend . '/restaurant/subscription.html',
            ]);
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->getNotificationData());
    }

    public function toArray(object $notifiable): array
    {
        return $this->getNotificationData();
    }

    protected function getNotificationData(): array
    {
        return [
            'type' => 'subscription.final',
            'subscription_id' => $this->subscription->id,
            'message' => 'Your subscription has ended. Your restaurant is now offline. Please renew to reactivate.',
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->subscription->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return 'subscription.final';
    }
}
