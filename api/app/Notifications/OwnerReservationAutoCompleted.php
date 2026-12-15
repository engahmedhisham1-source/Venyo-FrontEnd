<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Release E1: dashboard notice that the system marked a booking Completed
 * because the restaurant did not close it within 48 hours.
 */
class OwnerReservationAutoCompleted extends Notification
{
    use Queueable;

    public function __construct(protected Reservation $reservation)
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

        return [
            'type' => 'reservation.auto_completed',
            'reservation_id' => $reservation->hashed_id,
            'user_name' => $reservation->user->name ?? 'A guest',
            'reservation_date' => optional($reservation->reservation_date)->format('Y-m-d'),
            'reservation_time' => $time,
            'message' => "You didn't close this booking within 48 hours; the system marked it Completed.",
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->reservation->restaurant->hashed_id];
    }

    public function broadcastAs(): string
    {
        return 'reservation.auto_completed';
    }
}
