<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class SubscriptionGraceNotification extends Notification
{
    use Queueable;

    protected Subscription $subscription;

    public function __construct(Subscription $subscription)
    {
        $this->subscription = $subscription;
    }

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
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
            'type' => 'subscription.grace',
            'subscription_id' => $this->subscription->id,
            'expires_at' => $this->subscription->expires_at->toIso8601String(),
            'message' => 'Your subscription has expired. You have a 2-day grace period to renew before your restaurant goes offline.',
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->subscription->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return 'subscription.grace';
    }
}
