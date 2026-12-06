@extends('emails.layout')

@section('title', 'About your reservation request')
@section('kicker', $wasExpired ? 'Request expired' : 'Request declined')
@section('preheader', $wasExpired
    ? 'Your request to ' . $restaurantName . ' expired without a reply.'
    : $restaurantName . ' could not take your reservation.')

@section('content')
    @include('emails.parts.heading', [
        'title' => $wasExpired ? 'Your request expired' : 'The restaurant could not take this booking',
        'intro' => $wasExpired
            ? 'Hi ' . e($userName) . ', ' . e($restaurantName) . ' did not respond in time, so we released your request. No charge was made.'
            : 'Hi ' . e($userName) . ', ' . e($restaurantName) . ' was not able to accept this reservation. No charge was made.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'danger',
        'title' => $wasExpired ? 'Not confirmed &mdash; the request timed out' : 'Not confirmed &mdash; declined by the restaurant',
        'text' => 'This usually means the tables for that time are already taken. Another time slot on the same day is often available.',
    ])

    @include('emails.parts.details', ['caption' => 'What you asked for', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $restaurantUrl, 'label' => 'Try another time'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Prefer somewhere else? <a href="{{ $browseUrl }}" style="color:#5f2265; font-weight:600; text-decoration:underline;">Browse restaurants</a>
        &mdash; there is usually a table nearby.
    </p>
@endsection
