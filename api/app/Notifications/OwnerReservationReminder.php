<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsOrderEmail;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Reminder notification sent to Restaurant Owner 1 hour before reservation.
 *
 * Channels: email, Pusher broadcast, dashboard notification list.
 * Recipient: RestaurantOwner
 */
class OwnerReservationReminder extends Notification
{
    use Queueable, BuildsReservationEmail, BuildsOrderEmail;

    protected Reservation $reservation;

    public function __construct(Reservation $reservation)
    {
        $this->reservation = $reservation;
    }

    public function via(object $notifiable): array
    {
        Log::channel('api')->info('Sending OwnerReservationReminder notification', [
            'notification_type' => 'OwnerReservationReminder',
            'recipient_type' => get_class($notifiable),
            'recipient_id' => $notifiable->id,
            'reservation_id' => $this->reservation->id,
            'channels' => ['mail', 'broadcast', 'database'],
        ]);

        return ['mail', 'broadcast', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reservation = $this->reservation->loadMissing(['restaurant', 'user']);
        $time = \Carbon\Carbon::parse($reservation->reservation_time)->format('g:i A');
        $guests = $reservation->guests_count
            ? $reservation->guests_count . ' ' . ($reservation->guests_count == 1 ? 'guest' : 'guests')
            : 'guests';

        // Only a paid pre-order is safe to start cooking.
        $order = $reservation->orders()
            ->where('payment_status', 'paid')
            ->with('items.menuItem')
            ->latest('id')
            ->first();

        return (new MailMessage)
            ->subject('Arriving at ' . $time . ' - ' . ($reservation->user->name ?? 'a guest') . ', ' . $guests)
            ->view('emails.owner-reservation-reminder', [
                'timeOnly'        => $time,
                'guestsLabel'     => $guests,
                'hasPaidPreOrder' => (bool) $order,
                'items'           => $order ? $this->orderItems($order) : [],
                'rows'            => $this->reservationRows($reservation, true),
                'boardUrl'        => $this->ownerReservationsUrl(),
            ]);
    }

    /**
     * Broadcast data for Pusher.
     */
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->getNotificationData());
    }

    /**
     * Store notification in database.
     */
    public function toArray(object $notifiable): array
    {
        return $this->getNotificationData();
    }

    protected function getNotificationData(): array
    {
        $time = \Carbon\Carbon::parse($this->reservation->reservation_time)->format('g:i A');

        return [
            'type' => 'reservation.reminder',
            'reservation_id' => $this->reservation->hashed_id,
            'user_name' => $this->reservation->user->name,
            'guests_count' => $this->reservation->guests_count,
            'reservation_time' => $time,
            'message' => "Reminder: {$this->reservation->user->name} has a reservation at {$time} (in ~1 hour)",
            'created_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Define the broadcast channel name.
     */
    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->reservation->restaurant->hashed_id];
    }

    /**
     * Define the broadcast event name.
     */
    public function broadcastAs(): string
    {
        return 'reservation.reminder';
    }
}
