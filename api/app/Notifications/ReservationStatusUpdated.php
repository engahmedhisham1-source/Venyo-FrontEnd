<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the customer when the restaurant accepts or rejects a pending
 * reservation, and when a request expires without an answer.
 */
class ReservationStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable, BuildsReservationEmail;

    public function __construct(public Reservation $reservation)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reservation = $this->reservation->loadMissing(['restaurant', 'user']);
        $restaurantName = $reservation->restaurant->name_en ?? 'the restaurant';

        $data = [
            'userName'       => $notifiable->name ?? 'there',
            'restaurantName' => $restaurantName,
            'when'           => $this->reservationWhen($reservation),
            'rows'           => $this->reservationRows($reservation),
            'detailsUrl'     => $this->reservationUrl($reservation),
            'profileUrl'     => $this->frontendUrl() . '/customer/my-profile.html#dining-history',
        ];

        if ($reservation->status === 'accepted') {
            return (new MailMessage)
                ->subject('Your table at ' . $restaurantName . ' is confirmed')
                ->view('emails.reservation-confirmed', $data + [
                    'canPreOrder' => true,
                    'preOrderUrl' => $this->frontendUrl() . '/customer/pre-order.html?reservation_id='
                        . ($reservation->hashed_id ?? $reservation->id),
                ]);
        }

        // 'canceled' here means the request timed out without the restaurant
        // answering; 'rejected' means they actively declined it.
        $wasExpired = $reservation->status !== 'rejected';
        $slug = $reservation->restaurant->slug ?? null;

        return (new MailMessage)
            ->subject($wasExpired
                ? 'Your reservation request at ' . $restaurantName . ' expired'
                : 'Your reservation at ' . $restaurantName . ' was not accepted')
            ->view('emails.reservation-declined', $data + [
                'wasExpired'    => $wasExpired,
                'restaurantUrl' => $slug
                    ? $this->frontendUrl() . '/customer/restaurant-details.html?slug=' . $slug
                    : $this->frontendUrl() . '/customer/restaurants.html',
                'browseUrl'     => $this->frontendUrl() . '/customer/restaurants.html',
            ]);
    }
}
