<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Notification sent to Restaurant Owner when a new reservation is created.
 *
 * Channels: email, Pusher broadcast, and the dashboard notification list.
 * Recipient: RestaurantOwner
 */
class ReservationCreated extends Notification
{
    use BuildsReservationEmail;

    protected Reservation $reservation;

    public function __construct(Reservation $reservation)
    {
        $this->reservation = $reservation;
    }

    /**
     * Email the owner as well as pushing to the dashboard — a booking that only
     * lands in the dashboard is missed whenever nobody has it open.
     */
    public function via(object $notifiable): array
    {
        Log::channel('api')->info('Sending ReservationCreated notification', [
            'notification_type' => 'ReservationCreated',
            'recipient_type' => get_class($notifiable),
            'recipient_id' => $notifiable->id,
            'reservation_id' => $this->reservation->id,
            'channels' => ['mail', 'database', 'broadcast'],
        ]);

        return ['mail', 'database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reservation = $this->reservation->loadMissing(['restaurant', 'user']);
        $restaurantName = $reservation->restaurant->name_en ?? 'your restaurant';
        $guestName = $reservation->user->name ?? 'A guest';
        $when = $this->reservationWhen($reservation);

        // auto_accept restaurants get a confirmed booking; everyone else has a
        // request sitting on the clock.
        $isAccepted = $reservation->status === 'accepted';

        return (new MailMessage)
            ->subject($isAccepted
                ? 'New confirmed reservation - ' . $when
                : 'Action needed: reservation request - ' . $when)
            ->view('emails.owner-reservation-status', [
                'headline'    => $isAccepted ? 'New reservation confirmed' : 'A reservation is waiting for your answer',
                'intro'       => $isAccepted
                    ? e($guestName) . ' booked a table and it was accepted automatically by your settings.'
                    : e($guestName) . ' requested a table. It is not confirmed until you accept it.',
                'tone'        => $isAccepted ? 'success' : 'warning',
                'bannerTitle' => $isAccepted ? 'Auto-accepted - the table is booked' : 'Awaiting your response',
                'bannerText'  => $isAccepted
                    ? 'Nothing to do. The guest has been told their table is confirmed.'
                    : 'Please accept or decline within <strong>10 minutes</strong>. If you do not respond, the request expires and the guest is told the table was not available.',
                'preheader'   => $guestName . ' - ' . $when,
                'rows'        => $this->reservationRows($reservation, true),
                'boardUrl'    => $this->ownerReservationsUrl(),
                'restaurantName' => $restaurantName,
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
     * Get notification data for both broadcast and database.
     */
    protected function getNotificationData(): array
    {
        $reservationDate = $this->reservation->reservation_date;
        $dateFormatted = $reservationDate instanceof \Carbon\Carbon
            ? $reservationDate->format('Y-m-d')
            : $reservationDate;

        return [
            'type' => 'reservation.created',
            'reservation_id' => $this->reservation->hashed_id,
            'status' => $this->reservation->status,
            // Release B: the campaign tag, shown in the pop-up and the notifications list
            'campaign_offer' => $this->reservation->campaign_id ? optional($this->reservation->campaign)->offer_text : null,
            'campaign_name' => $this->reservation->campaign_id ? optional($this->reservation->campaign)->name : null,
            'user_name' => $this->reservation->user->name,
            'user_phone' => $this->reservation->user->phone,
            'guests_count' => $this->reservation->guests_count,
            'reservation_date' => $dateFormatted,
            'reservation_time' => $this->reservation->reservation_time,
            'occasion' => $this->reservation->occasion,
            'message' => 'New reservation received from ' . $this->reservation->user->name,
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
        return 'reservation.created';
    }
}
