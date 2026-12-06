@extends('emails.layout')

@section('title', 'Your table is in one hour')
@section('kicker', 'Reminder')
@section('preheader', 'Your table at ' . $restaurantName . ' is in about an hour.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'See you in about an hour',
        'intro' => 'Hi ' . e($userName) . ', this is a quick reminder about your table at ' . e($restaurantName) . '.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'info',
        'title' => 'Your table is held for 30 minutes',
        'text' => 'If you are running late, call the restaurant so they can hold it for you.',
    ])

    @include('emails.parts.details', ['caption' => 'Your reservation', 'rows' => $rows])

    @if($directionsUrl)
        @include('emails.parts.button', ['url' => $directionsUrl, 'label' => 'Get directions', 'tone' => 'gold'])
    @endif

    @include('emails.parts.button', ['url' => $detailsUrl, 'label' => 'View reservation'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Cannot make it? <strong style="color:#5d5262;">You can cancel at any time from
        <a href="{{ $profileUrl }}" style="color:#5f2265; text-decoration:underline;">your profile</a>.</strong>
        Cancelling early frees the table for someone else.
    </p>
@endsection
