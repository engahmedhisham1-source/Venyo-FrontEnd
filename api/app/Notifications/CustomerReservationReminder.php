<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the guest roughly an hour before their table, and a reminder that
 * they can still cancel from their profile if plans changed.
 */
class CustomerReservationReminder extends Notification implements ShouldQueue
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
        $restaurant = $reservation->restaurant;
        $restaurantName = $restaurant->name_en ?? 'the restaurant';

        $directions = $restaurant->google_maps_link
            ?: ($restaurant->name_en
                ? 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($restaurant->name_en)
                : null);

        return (new MailMessage)
            ->subject('Reminder: your table at ' . $restaurantName . ' is in an hour')
            ->view('emails.reservation-reminder', [
                'userName'       => $notifiable->name ?? 'there',
                'restaurantName' => $restaurantName,
                'rows'           => $this->reservationRows($reservation),
                'detailsUrl'     => $this->reservationUrl($reservation),
                'profileUrl'     => $this->frontendUrl() . '/customer/my-profile.html#dining-history',
                'directionsUrl'  => $directions,
            ]);
    }
}
