@extends('emails.layout')

@section('title', $restaurantName . ': ' . $offerText)
@section('kicker', $restaurantName)
@section('preheader', $offerText)

@section('content')
    @include('emails.parts.heading', [
        'title' => $offerText,
        'intro' => 'Hi ' . e($firstName) . ', ' . e($intro),
    ])

    @foreach ($photos as $photo)
        <p style="margin:0 0 14px; text-align:center;">
            <img src="{{ $photo }}" alt="" width="520" style="max-width:100%; height:auto; border-radius:12px; border:0;">
        </p>
    @endforeach

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;">
        @foreach ($terms as $term)
            <tr>
                <td style="padding:4px 0; color:#5c4f61; font-size:14px; line-height:1.6;">&bull; {{ $term }}</td>
            </tr>
        @endforeach
    </table>

    @include('emails.parts.button', ['url' => $bookUrl, 'label' => 'Book with this offer'])

    <p style="margin:0 0 10px; color:#8a7d8f; font-size:13px; line-height:1.7;">
        You are receiving this because you are a guest of {{ $restaurantName }} on Venyo. The offer is given by {{ $restaurantName }} on its own bill.
    </p>
    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        <a href="{{ $unsubscribeUrl }}" style="color:#5f2265; text-decoration:underline;">Unsubscribe</a>
    </p>
@endsection
