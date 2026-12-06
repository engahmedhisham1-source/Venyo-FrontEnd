@extends('emails.layout')

@section('title', 'Have you dined at ' . $restaurantName . '?')
@section('kicker', $restaurantName)
@section('preheader', $restaurantName . ' would like to confirm that you have dined with them.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Have you dined at ' . e($restaurantName) . '?',
        'intro' => 'Hi ' . e($guestName) . ', ' . e($restaurantName) . ' added you to its guest list on Venyo and told us you have dined with them. Please confirm, so that you only hear from restaurants you really know.',
    ])

    @include('emails.parts.button', ['url' => $yesUrl, 'label' => "Yes, I've dined there"])

    <p style="margin:0 0 18px; color:#5c4f61; font-size:14px; line-height:1.7;">
        Not you? <a href="{{ $noUrl }}" style="color:#5f2265; font-weight:600; text-decoration:underline;">No, I never dined there</a>
        &mdash; we will remove you from {{ $restaurantName }}'s list.
    </p>

    <p style="margin:0 0 12px; color:#8a7d8f; font-size:13px; line-height:1.7;">
        You will receive offers from {{ $restaurantName }} only if you answer Yes. This message was sent by Venyo on behalf of {{ $restaurantName }}.
    </p>
    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Do not want any emails from {{ $restaurantName }}? <a href="{{ $unsubscribeUrl }}" style="color:#5f2265; text-decoration:underline;">Unsubscribe</a>.
    </p>
@endsection
