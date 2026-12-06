@extends('emails.layout')

@section('title', 'Your subscription ends in ' . $daysLabel)
@section('kicker', 'Subscription')
@section('preheader', 'Your Venyo subscription ends in ' . $daysLabel . ' — renew to stay visible to guests.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Your subscription ends in ' . $daysLabel,
        'intro' => 'Renew before it runs out and ' . e($restaurantName) . ' keeps taking reservations without a break.',
    ])

    @include('emails.parts.banner', [
        'tone' => $daysLeft <= 1 ? 'danger' : 'warning',
        'title' => 'Ends on ' . $expiresAt,
        'text' => 'When a subscription lapses, your restaurant is hidden from guests and stops receiving new reservations until it is renewed.',
    ])

    @include('emails.parts.details', ['caption' => 'Subscription', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $renewUrl, 'label' => 'Renew now'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Already renewed? Then you can ignore this &mdash; the new period starts automatically when the current one ends.
    </p>
@endsection
