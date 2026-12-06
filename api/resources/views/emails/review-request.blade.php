@extends('emails.layout')

@section('title', 'How was ' . $restaurantName . '?')
@section('kicker', 'Your feedback')
@section('preheader', 'Tell us how it went at ' . $restaurantName . ' — it takes about a minute.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'How was ' . e($restaurantName) . '?',
        'intro' => 'Hi ' . e($userName) . ', if you dined with us, we would love your feedback. A short review helps the restaurant and helps the next guest choose well.',
    ])

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 26px;">
        <tr>
            <td align="center" style="background:#f9f3e4; border:1px solid #ecd9a8; border-radius:14px; padding:26px 20px;">
                <div style="color:#8a6410; font-size:13px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase; margin-bottom:10px;">
                    Rate your visit
                </div>
                <div style="font-size:30px; letter-spacing:8px; color:#d7ab42;">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
                <div style="margin-top:10px; color:#8a6410; font-size:13px;">It takes less than a minute</div>
            </td>
        </tr>
    </table>

    @include('emails.parts.details', ['caption' => 'Your visit', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $reviewUrl, 'label' => 'Write your review'])

    <p style="margin:0 0 12px; color:#8a7d8f; font-size:13px; line-height:1.7;">
        The link takes you straight to the review form &mdash; you stay signed in, so there is no password to type.
    </p>
    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        You can also find it under <em>Dining History</em> in
        <a href="{{ $profileUrl }}" style="color:#5f2265; font-weight:600; text-decoration:underline;">your profile</a>.
    </p>
@endsection
