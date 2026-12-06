@extends('emails.layout')

@section('title', 'Your pre-order payment did not go through')
@section('kicker', 'Payment failed')
@section('preheader', 'The payment for your pre-order at ' . $restaurantName . ' was declined. Your table is unaffected.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'The payment did not go through',
        'intro' => 'Hi ' . e($userName) . ', we could not take the deposit for your pre-order at ' . e($restaurantName) . '. Nothing was charged.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'danger',
        'title' => 'Pre-order not confirmed',
        'text' => $reason
            ? 'Reason given by the bank: <strong>' . e($reason) . '</strong>'
            : 'The bank declined the transaction without giving a reason.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'info',
        'title' => 'Your table is still booked',
        'text' => 'Only the pre-order failed. Your reservation is unaffected &mdash; you can order at the restaurant as normal.',
    ])

    @include('emails.parts.details', ['caption' => 'Order details', 'rows' => $paymentRows])

    @include('emails.parts.button', ['url' => $retryUrl, 'label' => 'Try the payment again'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Declines usually come from the card issuer &mdash; an expired card, a daily limit, or online payments switched off.
        Trying a different card normally fixes it.
    </p>
@endsection
