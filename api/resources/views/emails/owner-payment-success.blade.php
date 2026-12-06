@extends('emails.layout')

@section('title', 'Payment received')
@section('kicker', 'Billing')
@section('preheader', 'We received your ' . $kind . ' payment of ' . $amount . ' EGP.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Payment received &mdash; you are all set',
        'intro' => 'Thank you. Your ' . $kind . ' payment went through and your account is active.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'success',
        'title' => $amount . ' EGP received',
        'text' => $activeUntil
            ? 'Your ' . $kind . ' is active until <strong>' . $activeUntil . '</strong>.'
            : 'Your ' . $kind . ' is now active.',
    ])

    @include('emails.parts.details', ['caption' => 'Payment details', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $dashboardUrl, 'label' => 'Open your dashboard'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Keep this email as your receipt. For an invoice, open Billing in your dashboard.
    </p>
@endsection
