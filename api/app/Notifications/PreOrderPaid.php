<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\BuildsOrderEmail;
use App\Notifications\Concerns\BuildsReservationEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class PreOrderPaid extends Notification
{
    use Queueable, BuildsReservationEmail, BuildsOrderEmail;

    protected Reservation $reservation;

    /**
     * Create a new notification instance.
     */
    public function __construct(Reservation $reservation)
    {
        $this->reservation = $reservation;
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    /**
     * The kitchen's copy: what to prepare, what the guest already paid, and
     * what is still to be collected at the table.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $reservation = $this->reservation->loadMissing(['restaurant', 'user']);

        $order = $reservation->orders()
            ->where('payment_status', 'paid')
            ->with('items.menuItem')
            ->latest('id')
            ->first();

        if (!$order) {
            return (new MailMessage)
                ->subject('A pre-order has been paid')
                ->view('emails.owner-reservation-status', [
                    'headline'       => 'A pre-order has been paid',
                    'intro'          => 'A guest paid for a pre-order on the booking below.',
                    'tone'           => 'success',
                    'bannerTitle'    => 'Payment received',
                    'bannerText'     => 'Open the dashboard for the full order.',
                    'preheader'      => 'A pre-order has been paid.',
                    'rows'           => $this->reservationRows($reservation, true),
                    'boardUrl'       => $this->ownerReservationsUrl(),
                    'restaurantName' => $reservation->restaurant->name_en ?? 'your restaurant',
                ]);
        }

        $percent = $this->depositPercent($order);

        return (new MailMessage)
            ->subject('Pre-order paid - ' . $this->reservationWhen($reservation) . ' - order ' . $order->order_number)
            ->view('emails.owner-preorder-paid', [
                'when'            => $this->reservationWhen($reservation),
                'orderNumber'     => $order->order_number,
                'items'           => $this->orderItems($order),
                'total'           => $this->money($order->total),
                'onlineAmount'    => $this->money($order->online_amount),
                'remainingAmount' => $this->money($order->remaining_amount),
                'settlementRows'  => [
                    'Order total' => $this->money($order->total) . ' EGP',
                    "Paid online by the guest ({$percent}%)" => $this->money($order->online_amount) . ' EGP',
                    'To collect at the table (' . (100 - $percent) . '%)' => $this->money($order->remaining_amount) . ' EGP',
                    'Venyo commission' => $this->money($order->venyo_commission) . ' EGP',
                    'Transferred to you from the deposit' => $this->money($order->restaurant_share) . ' EGP',
                ],
                'rows'            => $this->reservationRows($reservation, true),
                'boardUrl'        => $this->ownerReservationsUrl(),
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
     * Store in database.
     */
    public function toArray(object $notifiable): array
    {
        return $this->getNotificationData();
    }

    /**
     * Notification payload with rich data.
     */
    protected function getNotificationData(): array
    {
        $reservationDate = $this->reservation->reservation_date;
        $dateFormatted = $reservationDate instanceof \Carbon\Carbon
            ? $reservationDate->format('Y-m-d')
            : $reservationDate;

        // Get the latest paid order
        $latestOrder = $this->reservation->orders()
            ->where('payment_status', 'paid')
            ->latest()
            ->first();

        $onlineAmount = $latestOrder ? $latestOrder->online_amount : 0;
        $orderNumber = $latestOrder ? ($latestOrder->order_number ?? 'N/A') : 'N/A';
        $itemCount = $latestOrder ? $latestOrder->items()->count() : 0;

        return [
            'type' => 'pre-order.paid',
            'reservation_id' => $this->reservation->hashed_id,
            'user_name' => $this->reservation->user?->name ?? 'Guest',
            'user_phone' => $this->reservation->user?->phone ?? '',
            'guests_count' => $this->reservation->guests_count,
            'reservation_date' => $dateFormatted,
            'reservation_time' => $this->reservation->reservation_time,
            'order_number' => $orderNumber,
            'online_amount' => $onlineAmount,
            'item_count' => $itemCount,
            'message' => ($this->reservation->user?->name ?? 'A guest') . " just paid EGP {$onlineAmount} for Order #{$orderNumber}.",
            'created_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Broadcast channel.
     */
    public function broadcastOn(): array
    {
        return ['private-restaurant.' . $this->reservation->restaurant->hashed_id];
    }

    /**
     * Broadcast event alias.
     */
    public function broadcastAs(): string
    {
        return 'pre-order.paid';
    }
}
