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
 * The customer's receipt once the pre-order deposit clears: what they ordered,
 * what was charged, what is still due at the table, and a link back to the
 * matching reservation.
 */
class OrderPaymentSuccess extends Notification implements ShouldQueue
{
    use Queueable, BuildsReservationEmail, BuildsOrderEmail;

    public function __construct(public Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing(['items.menuItem', 'reservation.restaurant', 'reservation.user']);
        $reservation = $order->reservation;
        $restaurantName = $reservation->restaurant->name_en ?? 'the restaurant';

        return (new MailMessage)
            ->subject('Pre-order confirmed at ' . $restaurantName . ' - order ' . $order->order_number)
            ->view('emails.preorder-paid', [
                'userName'        => $notifiable->name ?? 'there',
                'restaurantName'  => $restaurantName,
                'orderNumber'     => $order->order_number,
                'items'           => $this->orderItems($order),
                'total'           => $this->money($order->total),
                'onlineAmount'    => $this->money($order->online_amount),
                'remainingAmount' => $this->money($order->remaining_amount),
                'paymentRows'     => $this->paymentRows($order),
                'rows'            => $this->reservationRows($reservation),
                'detailsUrl'      => $this->reservationUrl($reservation),
            ]);
    }
}
