<?php

namespace App\Mail;

use App\Models\CampaignRecipient;
use App\Services\CampaignService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Release B: the one offer e-mail of a campaign, for one diner.
 * All wording is ready-made by Venyo. The manager only filled in the blanks.
 */
class CampaignMail extends Mailable
{
    public function __construct(public CampaignRecipient $recipient)
    {
    }

    protected function frontend(): string
    {
        return rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');
    }

    protected function unsubscribeUrl(): string
    {
        return $this->frontend() . '/customer/guest-response.html?type=unsubscribe&t='
            . $this->recipient->guest->unsubscribe_token . '&c=' . $this->recipient->token;
    }

    public function envelope(): Envelope
    {
        $campaign = $this->recipient->campaign;
        $name = $campaign->restaurant->name_en ?? 'A restaurant';

        return new Envelope(
            from: new Address(config('mail.from.address'), $name . ' via Venyo'),
            subject: app(CampaignService::class)->subject($campaign),
        );
    }

    public function content(): Content
    {
        $service = app(CampaignService::class);
        $campaign = $this->recipient->campaign;
        $restaurant = $campaign->restaurant;
        $name = $restaurant->name_en ?? 'the restaurant';
        $first = trim(explode(' ', trim((string) $this->recipient->name))[0] ?? '');

        return new Content(
            view: 'emails.campaign',
            with: [
                'firstName'      => $first !== '' ? $first : 'there',
                'restaurantName' => $name,
                'intro'          => $service->introLine((array) $campaign->offer, $name),
                'offerText'      => $campaign->offer_text,
                'terms'          => $service->termsLines($campaign),
                'photos'         => $service->itemPhotos((array) $campaign->offer),
                'bookUrl'        => $this->frontend() . '/customer/restaurant-details.html?slug='
                    . urlencode((string) $restaurant->slug) . '&offer=' . $this->recipient->token,
                'unsubscribeUrl' => $this->unsubscribeUrl(),
            ],
        );
    }
}
