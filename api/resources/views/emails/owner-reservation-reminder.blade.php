@extends('emails.layout')

@section('title', 'A table is booked in one hour')
@section('kicker', 'Upcoming reservation')
@section('preheader', 'A guest arrives at ' . $timeOnly . ' — ' . $guestsLabel . '.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'A guest arrives in about an hour',
        'intro' => 'Here are the details so the table is ready before they walk in.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'warning',
        'title' => 'Arriving at ' . $timeOnly,
        'text' => $hasPaidPreOrder
            ? 'This guest has a <strong>paid pre-order</strong> &mdash; start preparing it now.'
            : 'No pre-order on this booking.',
    ])

    @include('emails.parts.details', ['caption' => 'Reservation details', 'rows' => $rows])

    @if(count($items))
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
            style="margin:0 0 26px; background:#f9f3e4; border:1px solid #ecd9a8; border-radius:12px;">
            <tr>
                <td colspan="2" style="padding:14px 20px 4px; color:#8a6410; font-size:11px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase;">
                    Pre-ordered items
                </td>
            </tr>
            @foreach($items as $item)
                <tr>
                    <td style="padding:8px 20px 8px; color:#2d1432; font-size:14px;">
                        <span style="color:#8a6410; font-weight:700;">{{ $item['quantity'] }}&times;</span> {{ $item['name'] }}
                    </td>
                </tr>
            @endforeach
            <tr><td style="padding:0 20px 14px;"></td></tr>
        </table>
    @endif

    @include('emails.parts.button', ['url' => $boardUrl, 'label' => 'Open the reservations board'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Hold the table for 30 minutes after the reserved time. After that you may release it if the guest has not arrived or been in touch.
    </p>
@endsection
