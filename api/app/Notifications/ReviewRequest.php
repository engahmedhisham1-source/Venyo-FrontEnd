<?php

namespace App\Notifications;

use App\Models\LoginLink;
use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent a couple of hours after the reservation time, asking the guest how it went.
 *
 * The link carries a login token so the guest goes straight to the review form
 * instead of being asked for a password they may not remember.
 */
class ReviewRequest extends Notification implements ShouldQueue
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

        // One-tap sign-in for this guest only, valid for two weeks.
        $authToken = LoginLink::issue($notifiable, 'review');

        return (new MailMessage)
            ->subject('How was your visit to ' . $restaurantName . '?')
            ->view('emails.review-request', [
                'userName'       => $notifiable->name ?? 'there',
                'restaurantName' => $restaurantName,
                'rows'           => $this->reservationRows($reservation),
                'reviewUrl'      => $this->reservationUrl($reservation, $authToken) . '&review=1',
                'profileUrl'     => $this->frontendUrl() . '/customer/my-profile.html?auth=' . $authToken . '#dining-history',
            ]);
    }
}
