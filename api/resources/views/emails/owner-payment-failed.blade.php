@extends('emails.layout')

@section('title', 'Your payment did not go through')
@section('kicker', 'Billing')
@section('preheader', 'The ' . $kind . ' payment of ' . $amount . ' EGP was declined.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'The payment did not go through',
        'intro' => 'We could not take your ' . $kind . ' payment. Nothing was charged.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'danger',
        'title' => 'Payment declined',
        'text' => $reason
            ? 'Reason given by the bank: <strong>' . e($reason) . '</strong>'
            : 'The bank declined the transaction without giving a reason.',
    ])

    @include('emails.parts.details', ['caption' => 'Attempted payment', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $retryUrl, 'label' => 'Try the payment again'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Your restaurant stays online until the current period ends. If the payment is still outstanding after that,
        your listing is hidden from guests until it is settled.
    </p>
@endsection
