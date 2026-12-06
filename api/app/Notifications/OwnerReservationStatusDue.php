<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Release 3 (H11): asks the restaurant to close an accepted reservation
 * (Complete, No-show or Cancel) 1 hour and 3 hours after its time.
 *
 * Channels: live pop-up (Pusher) + dashboard notification list. No email, so a
 * busy restaurant does not get two emails per reservation.
 */
class OwnerReservationStatusDue extends Notification
{
    use Queueable;

    public function __construct(protected Reservation $reservation, protected int $hoursAfter)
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
        $hours = $this->hoursAfter;

        return [
            'type' => 'reservation.status_due',
            'reservation_id' => $reservation->hashed_id,
            'user_name' => $name,
            'guests_count' => $reservation->guests_count,
            'reservation_time' => $time,
            'hours_after' => $hours,
            'message' => "{$name}'s reservation at {$time} was {$hours} hour" . ($hours > 1 ? 's' : '')
                . " ago and is still open. Please mark it Complete, No-show or Cancel.",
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
