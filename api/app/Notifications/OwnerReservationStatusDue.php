<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Release E1: asks the restaurant to close an accepted reservation
 * 1.5 hours (90 minutes) after its time.
 *
 * Channels: live pop-up (Pusher) + dashboard notification list. No email.
 */
class OwnerReservationStatusDue extends Notification
{
    use Queueable;

    public function __construct(protected Reservation $reservation, protected int $minutesAfter = 90)
    {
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
        $reservation = $this->reservation->loadMissing('user');
        $time = \Carbon\Carbon::parse($reservation->reservation_time)->format('g:i A');
        $name = $reservation->user->name ?? 'A guest';
        $hours = round($this->minutesAfter / 60, 1);
        $label = rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . ' hour' . ($hours > 1 ? 's' : '');

        return [
            'type' => 'reservation.status_due',
            'reservation_id' => $reservation->hashed_id,
            'user_name' => $name,
            'guests_count' => $reservation->guests_count,
            'reservation_time' => $time,
            'minutes_after' => $this->minutesAfter,
            'hours_after' => $hours,
            'message' => "{$name}'s reservation at {$time} was {$label} ago and is still open. Please mark it Complete, No-show or Cancel.",
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->reservation->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return 'reservation.status_due';
    }
}
