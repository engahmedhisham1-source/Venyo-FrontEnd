<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Renewal reminder. Sent twice — three days out, then again one day out —
 * so a lapse never comes as a surprise.
 */
class SubscriptionWarningNotification extends Notification
{
    use Queueable;

    protected Subscription $subscription;
    protected int $daysLeft;

    public function __construct(Subscription $subscription, int $daysLeft = 3)
    {
        $this->subscription = $subscription;
        $this->daysLeft = $daysLeft;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subscription = $this->subscription->loadMissing(['restaurant', 'plan']);
        $restaurantName = $subscription->restaurant->name_en ?? 'your restaurant';
        $expiresAt = $subscription->expires_at?->format('l, d F Y') ?? 'soon';
        $frontend = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');

        return (new MailMessage)
            ->subject('Your Venyo subscription ends in ' . $this->daysLabel() . ' - ' . $restaurantName)
            ->view('emails.owner-subscription-expiring', [
                'restaurantName' => $restaurantName,
                'daysLeft'       => $this->daysLeft,
                'daysLabel'      => $this->daysLabel(),
                'expiresAt'      => $expiresAt,
                'rows'           => array_filter([
                    'Restaurant' => e($restaurantName),
                    'Plan'       => $subscription->plan->name ?? null,
                    'Ends on'    => $expiresAt,
                    'Status'     => ucfirst((string) $subscription->status),
                ], fn($v) => $v !== null && $v !== ''),
                'renewUrl'       => $frontend . '/restaurant/subscription.html',
            ]);
    }

    protected function daysLabel(): string
    {
        return $this->daysLeft <= 1 ? '1 day' : $this->daysLeft . ' days';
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
            'type' => 'subscription.warning',
            'subscription_id' => $this->subscription->id,
            'days_left' => $this->daysLeft,
            'expires_at' => $this->subscription->expires_at?->toIso8601String(),
            'message' => 'Your subscription expires in ' . $this->daysLabel() . '. Please renew to avoid service interruption.',
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->subscription->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return 'subscription.warning';
    }
}
