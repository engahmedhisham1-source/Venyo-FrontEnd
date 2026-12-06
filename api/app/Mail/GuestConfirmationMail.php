<?php

namespace App\Mail;

use App\Models\RestaurantGuest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Release A (CRM): the one free confirmation e-mail sent to a person a restaurant imported.
 * It is NOT a campaign. It asks one question: "Have you dined at this restaurant?"
 */
class GuestConfirmationMail extends Mailable
{
    public function __construct(public RestaurantGuest $guest)
    {
    }

    public function envelope(): Envelope
    {
        $name = $this->guest->restaurant->name_en ?? 'a restaurant';

        return new Envelope(
            from: new Address(config('mail.from.address'), $name . ' via Venyo'),
            subject: 'Have you dined at ' . $name . '?',
        );
    }

    public function content(): Content
    {
        $base = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/') . '/customer/guest-response.html';

        return new Content(
            view: 'emails.guest-confirmation',
            with: [
                'guestName'      => $this->guest->name,
                'restaurantName' => $this->guest->restaurant->name_en ?? 'the restaurant',
                'yesUrl'         => $base . '?type=confirm&answer=yes&t=' . $this->guest->import_confirm_token,
                'noUrl'          => $base . '?type=confirm&answer=no&t=' . $this->guest->import_confirm_token,
                'unsubscribeUrl' => $base . '?type=unsubscribe&t=' . $this->guest->unsubscribe_token,
            ],
        );
    }
}
