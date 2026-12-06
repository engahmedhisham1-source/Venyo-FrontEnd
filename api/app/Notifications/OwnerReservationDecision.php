<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The restaurant's own record of a decision it just made on a pending
 * reservation. Staff often accept from one device and cook from another, so
 * the accepted/declined outcome is mailed to the account as well.
 */
class OwnerReservationDecision extends Notification implements ShouldQueue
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
        $guestName = $reservation->user->name ?? 'the guest';
        $when = $this->reservationWhen($reservation);
        $accepted = $reservation->status === 'accepted';

        return (new MailMessage)
            ->subject($accepted
                ? 'Reservation accepted - ' . $when
                : 'Reservation declined - ' . $when)
            ->view('emails.owner-reservation-status', [
                'headline'    => $accepted ? 'You accepted this reservation' : 'You declined this reservation',
                'intro'       => $accepted
                    ? 'Confirmed. ' . e($guestName) . ' has been emailed that the table is theirs.'
                    : e($guestName) . ' has been told the table was not available and the slot is free again.',
                'tone'        => $accepted ? 'success' : 'danger',
                'bannerTitle' => $accepted ? 'Confirmed - please hold the table' : 'Declined - slot released',
                'bannerText'  => $accepted
                    ? 'Hold the table for 30 minutes after the reserved time. The guest may now add a pre-order.'
                    : 'Nothing further is needed from you.',
                'preheader'   => ($accepted ? 'Accepted' : 'Declined') . ' - ' . $guestName . ' - ' . $when,
                'rows'        => $this->reservationRows($reservation, true),
                'boardUrl'    => $this->ownerReservationsUrl(),
                'restaurantName' => $reservation->restaurant->name_en ?? 'your restaurant',
            ]);
    }
}
