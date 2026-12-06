<?php

namespace App\Notifications;

use App\Models\PaymentTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the restaurant a subscription or promotion payment was declined.
 */
class PaymentFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public PaymentTransaction $transaction;

    public function __construct(PaymentTransaction $transaction)
    {
        $this->transaction = $transaction;
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $transaction = $this->transaction;
        $invoice = $transaction->invoice;
        $restaurant = $transaction->restaurant;
        $isPromotion = (bool) ($invoice?->restaurant_promotion_id);
        $kind = $isPromotion ? 'promotion' : 'subscription';
        $amount = number_format((float) $transaction->amount, 2);
        $frontend = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');

        $rows = array_filter([
            'Restaurant'     => e($restaurant->name_en ?? '-'),
            'Invoice'        => $invoice?->invoice_number,
            'Amount'         => $amount . ' EGP',
            'Payment method' => $transaction->card_brand
                ? strtoupper($transaction->card_brand) . ' ****' . $transaction->card_last_four
                : ($transaction->payment_method ? ucfirst($transaction->payment_method) : null),
            'Attempted on'   => optional($transaction->created_at)->format('d F Y, g:i A'),
        ], fn($v) => $v !== null && $v !== '');

        return (new MailMessage)
            ->subject('Action needed: your Venyo ' . $kind . ' payment was declined')
            ->view('emails.owner-payment-failed', [
                'kind'     => $kind,
                'amount'   => $amount,
                'reason'   => $transaction->failure_reason,
                'rows'     => $rows,
                'retryUrl' => $isPromotion
                    ? $frontend . '/restaurant/promotions.html'
                    : $frontend . '/restaurant/subscription.html',
            ]);
    }
}
