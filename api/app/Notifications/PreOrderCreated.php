<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Notifications\Messages\BroadcastMessage;

class PreOrderCreated extends Notification
{
    use Queueable;

    protected Reservation $reservation;
    protected ?Order $order;

    /**
     * Create a new notification instance.
     */
    public function __construct(Reservation $reservation, ?Order $order = null)
    {
        $this->reservation = $reservation;
        $this->order = $order;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        Log::channel('api')->info('Sending PreOrderCreated notification', [
            'notification_type' => 'PreOrderCreated',
            'recipient_type' => get_class($notifiable),
            'recipient_id' => $notifiable->id,
            'reservation_id' => $this->reservation->id,
            'channels' => ['database', 'broadcast'],
        ]);

        return ['database', 'broadcast'];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->getNotificationData());
    }



    public function toArray(object $notifiable): array
    {
        return $this->getNotificationData();
    }

    protected function getNotificationData(): array
    {
        $reservationDate = $this->reservation->reservation_date;
        $dateFormatted = $reservationDate instanceof \Carbon\Carbon
            ? $reservationDate->format('Y-m-d')
            : $reservationDate;

        $userName = $this->reservation->user?->name ?? 'Guest';

        // Resolve the order (passed explicitly, or fall back to the reservation's latest order)
        $order = $this->order ?? $this->reservation->orders()->latest('id')->first();

        // Build the list of ordered dishes so the restaurant can see what was requested
        $items = [];
        $itemsSummaryParts = [];
        if ($order) {
            $order->loadMissing('items.menuItem');
            foreach ($order->items as $item) {
                $itemName = $item->menuItem?->name_en
                    ?: $item->menuItem?->name_ar
                    ?: 'Item';
                $quantity = (int) $item->quantity;

                $items[] = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => (float) $item->price,
                    'special_instructions' => $item->special_instructions,
                ];
                $itemsSummaryParts[] = $quantity . '× ' . $itemName;
            }
        }

        $itemsSummary = implode(', ', $itemsSummaryParts);

        $message = 'New pre-order received (Pending Payment) from ' . $userName;
        if ($itemsSummary !== '') {
            $message .= ': ' . $itemsSummary;
        }

        return [
            'type' => 'pre-order.created',
            'reservation_id' => $this->reservation->hashed_id,
            'order_id' => $order?->hashed_id,
            'order_number' => $order?->order_number,
            'user_name' => $userName,
            'user_phone' => $this->reservation->user?->phone ?? '',
            'guests_count' => $this->reservation->guests_count,
            'reservation_date' => $dateFormatted,
            'reservation_time' => $this->reservation->reservation_time,
            'items' => $items,
            'items_summary' => $itemsSummary,
            'total' => $order ? (float) $order->total : null,
            'message' => $message,
            'status' => 'pending_payment',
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
        return 'pre-order.created';
    }

}
