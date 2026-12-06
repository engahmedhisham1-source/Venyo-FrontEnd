@extends('emails.layout')

@section('title', 'Your table is confirmed')
@section('kicker', 'Reservation confirmed')
@section('preheader', 'Your table at ' . ($restaurantName) . ' is confirmed for ' . $when . '.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Your table is confirmed',
        'intro' => 'Hi ' . e($userName) . ', ' . e($restaurantName) . ' has confirmed your reservation. Here is everything you need.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'success',
        'title' => 'Confirmed &mdash; nothing else to do',
        'text' => 'Just arrive on time. Your table is held for 30 minutes after the reserved time.',
    ])

    @include('emails.parts.details', ['caption' => 'Reservation details', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $detailsUrl, 'label' => 'View reservation'])

    @if($canPreOrder)
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
            style="margin:0 0 26px; background:#f9f3e4; border:1px solid #ecd9a8; border-radius:12px;">
            <tr>
                <td style="padding:18px 20px;">
                    <div style="color:#8a6410; font-size:15px; font-weight:700;">Skip the wait &mdash; pre-order your meal</div>
                    <div style="margin-top:6px; color:#8a6410; font-size:13.5px; line-height:1.65;">
                        Choose your dishes now and the kitchen will have them ready when you arrive.
                        <a href="{{ $preOrderUrl }}" style="color:#5f2265; font-weight:700; text-decoration:underline;">Browse the menu</a>
                    </div>
                </td>
            </tr>
        </table>
    @endif

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Plans changed? You can cancel any time from
        <a href="{{ $profileUrl }}" style="color:#5f2265; font-weight:600; text-decoration:underline;">your profile</a>.
    </p>
@endsection
