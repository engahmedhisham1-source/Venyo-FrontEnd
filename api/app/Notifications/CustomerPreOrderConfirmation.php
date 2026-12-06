<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class CustomerPreOrderConfirmation extends Notification implements ShouldQueue
{
    use Queueable;

    protected Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    public function via(object $notifiable): array
    {
        Log::channel('api')->info('Sending CustomerPreOrderConfirmation notification', [
            'notification_type' => 'CustomerPreOrderConfirmation',
            'recipient_type' => get_class($notifiable),
            'recipient_id' => $notifiable->id,
            'order_id' => $this->order->id,
            'channels' => ['mail'],
        ]);

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reservation = $this->order->reservation;
        $restaurantName = $reservation->restaurant->name_en;
        $orderNumber = $this->order->order_number ?? 'N/A';
        $totalAmount = number_format($this->order->total_amount, 2);

        $date = $reservation->reservation_date instanceof \Carbon\Carbon
            ? $reservation->reservation_date->format('l, F j, Y')
            : $reservation->reservation_date;

        $time = \Carbon\Carbon::parse($reservation->reservation_time)->format('g:i A');

        $mailMessage = (new MailMessage)
            ->subject("Pre-Order Confirmation - {$restaurantName}")
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line("Your pre-order for your upcoming reservation at **{$restaurantName}** has been confirmed.")
            ->line("**Order Number:** #{$orderNumber}")
            ->line("**Reservation Details:**")
            ->line("📅 **Date:** {$date}")
            ->line("🕐 **Time:** {$time}")
            ->line("👥 **Guests:** {$reservation->guests_count}")
            ->line("---")
            ->line("**Pre-Order Items Summary:**");

        foreach ($this->order->items as $item) {
            $name = $item->menuItem?->name_en ?? 'Item';
            $mailMessage->line("- {$item->quantity}x {$name} (" . number_format($item->price * $item->quantity, 2) . " EGP)");
        }

        $mailMessage->line("---")
            ->line("**Total Order Amount:** {$totalAmount} EGP");

        if ($this->order->online_amount == 0) {
            $mailMessage->line("**Payment Status:** Free Pre-Order (100% due at restaurant)");
        } else {
            $mailMessage->line("**Paid Online:** " . number_format($this->order->online_amount, 2) . " EGP")
                ->line("**Remaining (at restaurant):** " . number_format($this->order->remaining_amount, 2) . " EGP");
        }

        $mailMessage->line('We look forward to serving you!')
            ->line('Thank you for using Venyo!');

        return $mailMessage;
    }
}
