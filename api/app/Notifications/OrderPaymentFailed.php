<?php

namespace App\Notifications;

use App\Models\Order;
use App\Notifications\Concerns\BuildsOrderEmail;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the customer their pre-order deposit was declined, and — importantly —
 * that the table itself is still theirs.
 */
class OrderPaymentFailed extends Notification implements ShouldQueue
{
    use Queueable, BuildsReservationEmail, BuildsOrderEmail;

    public function __construct(public Order $order, public ?string $reason = null)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing(['items.menuItem', 'reservation.restaurant']);
        $reservation = $order->reservation;
        $restaurantName = $reservation->restaurant->name_en ?? 'the restaurant';

        return (new MailMessage)
            ->subject('Action needed: pre-order payment declined at ' . $restaurantName)
            ->view('emails.preorder-failed', [
                'userName'       => $notifiable->name ?? 'there',
                'restaurantName' => $restaurantName,
                'reason'         => $this->reason,
                'paymentRows'    => $this->paymentRows($order),
                'retryUrl'       => $this->frontendUrl() . '/customer/pre-order.html?reservation_id='
                    . ($reservation->hashed_id ?? $reservation->id),
            ]);
    }
}
