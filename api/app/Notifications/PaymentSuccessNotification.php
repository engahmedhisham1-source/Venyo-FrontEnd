<?php

namespace App\Notifications;

use App\Models\PaymentTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Receipt for a restaurant's subscription or promotion payment.
 */
class PaymentSuccessNotification extends Notification implements ShouldQueue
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
        // Release B: a campaign credit top-up gets its own wording.
        $isCredits = (bool) ($invoice?->credits);
        $kind = $isCredits ? 'campaign credits top-up' : ($isPromotion ? 'promotion' : 'subscription');
        $amount = number_format((float) $transaction->amount, 2);
        $frontend = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');

        Log::channel('billing')->info('Building success email content', [
            'transaction_id' => $transaction->id,
            'invoice' => $invoice?->invoice_number,
            'amount' => $transaction->amount,
            'is_promotion' => $isPromotion,
            'recipient' => $notifiable->email,
        ]);

        $activeUntil = $isCredits ? null : ($isPromotion
            ? optional($invoice?->promotion?->end_date)->format('d F Y')
            : $invoice?->subscription?->expires_at?->format('d F Y'));

        $rows = array_filter([
            'Restaurant'     => e($restaurant->name_en ?? '-'),
            'Invoice'        => $invoice?->invoice_number,
            'Plan'           => ($isPromotion || $isCredits) ? null : ($invoice?->subscription?->plan?->name),
            'Credits added'  => $isCredits ? number_format((int) $invoice->credits) : null,
            'Amount paid'    => $amount . ' EGP',
            'Payment method' => $transaction->card_brand
                ? strtoupper($transaction->card_brand) . ' ****' . $transaction->card_last_four
                : ($transaction->payment_method ? ucfirst($transaction->payment_method) : null),
            'Reference'      => $transaction->paymob_transaction_id,
            'Paid on'        => optional($transaction->created_at)->format('d F Y, g:i A'),
        ], fn($v) => $v !== null && $v !== '');

        return (new MailMessage)
            ->subject($isCredits
                ? 'Payment received - ' . number_format((int) $invoice->credits) . ' campaign credits added'
                : 'Payment received - your Venyo ' . $kind . ' is active')
            ->view('emails.owner-payment-success', [
                'kind'         => $kind,
                'amount'       => $amount,
                'activeUntil'  => $activeUntil,
                'rows'         => $rows,
                'dashboardUrl' => $frontend . '/restaurant/dashboard.html',
            ]);
    }
}
