<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the customer the moment a reservation is created.
 *
 * Restaurants either auto-accept or review each request by hand, so this
 * notification picks the matching email instead of promising a confirmation
 * the restaurant has not actually given yet.
 */
class CustomerReservationConfirmation extends Notification implements ShouldQueue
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
        $isConfirmed = $reservation->status === 'accepted';

        $data = [
            'userName'       => $notifiable->name ?? 'there',
            'restaurantName' => $restaurantName,
            'when'           => $this->reservationWhen($reservation),
            'rows'           => $this->reservationRows($reservation),
            'detailsUrl'     => $this->reservationUrl($reservation),
            'profileUrl'     => $this->frontendUrl() . '/customer/my-profile.html#dining-history',
        ];

        if ($isConfirmed) {
            return (new MailMessage)
                ->subject('Your table at ' . $restaurantName . ' is confirmed')
                ->view('emails.reservation-confirmed', $data + [
                    'canPreOrder' => true,
                    'preOrderUrl' => $this->frontendUrl() . '/customer/pre-order.html?reservation_id='
                        . ($reservation->hashed_id ?? $reservation->id),
                ]);
        }

        return (new MailMessage)
            ->subject('Reservation request sent to ' . $restaurantName)
            ->view('emails.reservation-pending', $data);
    }
}
