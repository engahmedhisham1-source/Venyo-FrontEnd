@extends('emails.layout')

@section('title', 'Your reservation request was sent')
@section('kicker', 'Awaiting approval')
@section('preheader', 'We sent your request to ' . $restaurantName . '. They usually reply within 10 minutes.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Request sent &mdash; waiting on the restaurant',
        'intro' => 'Hi ' . e($userName) . ', we passed your booking to ' . e($restaurantName)
            . '. They review each request themselves, so this one is not confirmed yet.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'warning',
        'title' => 'Pending approval',
        'text' => 'The restaurant has 10 minutes to accept or decline. We will email you the moment they respond &mdash; you do not need to do anything now.',
    ])

    @include('emails.parts.details', ['caption' => 'Requested reservation', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $detailsUrl, 'label' => 'Track this request'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Changed your mind? Cancel the request any time from
        <a href="{{ $profileUrl }}" style="color:#5f2265; font-weight:600; text-decoration:underline;">your profile</a>.
    </p>
@endsection
