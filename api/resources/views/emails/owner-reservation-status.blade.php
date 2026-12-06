@extends('emails.layout')

@section('title', $headline)
@section('kicker', 'Reservations')
@section('preheader', $preheader)

@section('content')
    @include('emails.parts.heading', [
        'title' => $headline,
        'intro' => $intro,
    ])

    @include('emails.parts.banner', [
        'tone' => $tone,
        'title' => $bannerTitle,
        'text' => $bannerText,
    ])

    @include('emails.parts.details', ['caption' => 'Reservation details', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $boardUrl, 'label' => 'Open the reservations board'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        You are receiving this because you manage <strong style="color:#5d5262;">{{ $restaurantName }}</strong> on Venyo.
    </p>
@endsection
