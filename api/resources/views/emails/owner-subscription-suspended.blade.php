@extends('emails.layout')

@section('title', 'Your restaurant is now hidden from guests')
@section('kicker', 'Subscription ended')
@section('preheader', e($restaurantName) . ' is no longer visible to guests. Renew to bring it back online.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Your subscription has ended',
        'intro' => $introText ?? ('The subscription for ' . e($restaurantName) . ' expired today, so the listing is now hidden from guests.'),
    ])

    @include('emails.parts.banner', [
        'tone' => 'danger',
        'title' => 'Listing suspended',
        'text' => 'Guests can no longer find or book ' . e($restaurantName) . ' on Venyo. Existing confirmed reservations are not affected &mdash; please still honour them.',
    ])

    @include('emails.parts.details', ['caption' => 'Subscription', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $renewUrl, 'label' => 'Renew and go back online'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Your menu, tables, settings and history are all kept. Renewing puts the listing straight back online &mdash; usually within a minute.
    </p>
@endsection
