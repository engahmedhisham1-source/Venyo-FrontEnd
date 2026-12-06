<?php

namespace App\Notifications\Concerns;

use App\Models\Reservation;
use Carbon\Carbon;

/**
 * Shared formatting for every reservation-related email, so the date, the
 * detail rows and the deep links read identically wherever they appear.
 */
trait BuildsReservationEmail
{
    protected function frontendUrl(): string
    {
        return rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');
    }

    /**
     * Reservation date and time as one human sentence, e.g.
     * "Tuesday, 02 September 2026 at 8:30 PM".
     */
    protected function reservationWhen(Reservation $reservation): string
    {
        $date = $reservation->reservation_date
            ? Carbon::parse($reservation->reservation_date)->format('l, d F Y')
            : 'Date to be confirmed';

        $time = $reservation->reservation_time
            ? Carbon::parse($reservation->reservation_time)->format('g:i A')
            : null;

        return $time ? "{$date} at {$time}" : $date;
    }

    /**
     * The rows shown in the grey detail block.
     */
    protected function reservationRows(Reservation $reservation, bool $forOwner = false): array
    {
        $rows = [
            'Reference'  => '#' . ($reservation->hashed_id ?? $reservation->id),
            'Restaurant' => e($reservation->restaurant->name_en ?? 'Restaurant'),
            'When'       => $this->reservationWhen($reservation),
            'Guests'     => $reservation->guests_count
                ? $reservation->guests_count . ' ' . ($reservation->guests_count == 1 ? 'guest' : 'guests')
                : null,
        ];

        if ($forOwner) {
            $rows['Guest name'] = e($reservation->user->name ?? '-');
            $rows['Phone'] = e($reservation->user->phone ?? '-');
        } else {
            $area = $reservation->restaurant->address ?? null;
            $rows['Address'] = $area ? e($area) : null;
        }

        // Release B: the campaign tag. The host gives the offer only when this line shows.
        if ($reservation->campaign_id && ($campaign = $reservation->campaign)) {
            $rows[$forOwner ? 'Campaign offer' : 'Your offer'] = e((string) $campaign->offer_text)
                . ($forOwner ? ' (campaign: ' . e((string) $campaign->name) . ')' : '');
        }

        $rows['Occasion'] = $reservation->occasion ? e($reservation->occasion) : null;
        $rows['Allergies'] = $reservation->allergies ? e($reservation->allergies) : null;
        $rows['Special request'] = $reservation->special_request ? e($reservation->special_request) : null;

        return array_filter($rows, fn($v) => $v !== null && $v !== '');
    }

    /**
     * Customer-facing link to this reservation.
     */
    protected function reservationUrl(Reservation $reservation, ?string $authToken = null): string
    {
        $url = $this->frontendUrl() . '/customer/reservation-details.html?reservation_id='
            . ($reservation->hashed_id ?? $reservation->id);

        return $authToken ? $url . '&auth=' . $authToken : $url;
    }

    /**
     * Restaurant-facing link to the reservations board.
     */
    protected function ownerReservationsUrl(): string
    {
        return $this->frontendUrl() . '/restaurant/reservations.html';
    }
}
