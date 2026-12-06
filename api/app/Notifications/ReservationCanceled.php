<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Notification sent to Restaurant Owner when a reservation is canceled by the customer.
 */
class ReservationCanceled extends Notification
{
    use BuildsReservationEmail;

    protected Reservation $reservation;

    public function __construct(Reservation $reservation)
    {
        $this->reservation = $reservation;
    }

    /**
     * Email as well as broadcast — a freed table is only useful if the
     * restaurant actually hears about it.
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reservation = $this->reservation->loadMissing(['restaurant', 'user']);
        $guestName = $reservation->user->name ?? 'A guest';
        $when = $this->reservationWhen($reservation);

        return (new MailMessage)
            ->subject('Reservation cancelled - ' . $when)
            ->view('emails.owner-reservation-status', [
                'headline'       => 'A guest cancelled their reservation',
                'intro'          => e($guestName) . ' cancelled their booking, so the table is free again.',
                'tone'           => 'danger',
                'bannerTitle'    => 'Cancelled by the guest',
                'bannerText'     => 'The slot is back in your availability and can be booked by someone else.',
                'preheader'      => $guestName . ' cancelled - ' . $when,
                'rows'           => $this->reservationRows($reservation, true),
                'boardUrl'       => $this->ownerReservationsUrl(),
                'restaurantName' => $reservation->restaurant->name_en ?? 'your restaurant',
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

    /**
     * Get notification data.
     */
    protected function getNotificationData(): array
    {
        $reservationDate = $this->reservation->reservation_date;
        $dateFormatted = $reservationDate instanceof \Carbon\Carbon
            ? $reservationDate->format('Y-m-d')
            : $reservationDate;

        return [
            'type' => 'reservation.canceled',
            'reservation_id' => $this->reservation->hashed_id,
            'user_name' => $this->reservation->user->name,
            'user_phone' => $this->reservation->user->phone,
            'guests_count' => $this->reservation->guests_count,
            'reservation_date' => $dateFormatted,
            'reservation_time' => $this->reservation->reservation_time,
            'message' => 'Reservation canceled by ' . $this->reservation->user->name,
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
        return 'reservation.canceled';
    }
}
