<?php

namespace App\Notifications;

use App\Models\Restaurant;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Release E1: grouped dashboard reminder about open (accepted) bookings.
 *  - closing:  sent at the restaurant's closing time for today's business day
 *  - next_day: sent at 4:00 PM for yesterday's business day
 */
class OwnerOpenBookingsReminder extends Notification
{
    use Queueable;

    public function __construct(
        protected Restaurant $restaurant,
        protected string $kind,
        protected int $openCount,
        protected string $message
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['broadcast', 'database'];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->data());
    }

    public function toArray(object $notifiable): array
    {
        return $this->data();
    }

    protected function data(): array
    {
        $type = $this->kind === 'next_day' ? 'reservation.next_day_reminder' : 'reservation.closing_reminder';

        return [
            'type' => $type,
            'restaurant_id' => $this->restaurant->hashed_id,
            'open_count' => $this->openCount,
            'open_bookings_link' => '/restaurant/reservations?open_only=1',
            'message' => $this->message,
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return $this->kind === 'next_day' ? 'reservation.next_day_reminder' : 'reservation.closing_reminder';
    }
}
