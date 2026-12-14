<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Release D3: sent to the diner when the restaurant's host marks his booking "Guest cancelled"
 * (the guest told the restaurant he is not coming). It lets him contact Venyo if that is wrong.
 */
class GuestCancellationRecorded extends Notification implements ShouldQueue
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

        return (new MailMessage)
            ->subject('Your booking at ' . $restaurantName . ' was marked as cancelled')
            ->view('emails.reservation-guest-cancelled', [
                'userName'       => $notifiable->name ?? 'there',
                'restaurantName' => $restaurantName,
                'rows'           => $this->reservationRows($reservation),
                'browseUrl'      => $this->frontendUrl() . '/customer/restaurants.html',
            ]);
    }
}
