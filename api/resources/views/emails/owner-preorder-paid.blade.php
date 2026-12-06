@extends('emails.layout')

@section('title', 'A pre-order has been paid')
@section('kicker', 'Pre-order')
@section('preheader', 'A paid pre-order is waiting for ' . $when . '.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'A pre-order has been paid',
        'intro' => 'A guest paid their deposit, so this order is confirmed. Please prepare it for their arrival.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'success',
        'title' => 'Confirmed &mdash; safe to prepare',
        'text' => 'Deposit of <strong>' . $onlineAmount . ' EGP</strong> collected online. Collect <strong>' . $remainingAmount . ' EGP</strong> from the guest at the table.',
    ])

    @if(count($items))
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
            style="margin:0 0 26px; background:#faf7fb; border:1px solid #efe8f1; border-radius:12px;">
            <tr>
                <td colspan="2" style="padding:14px 20px 4px; color:#8a7d8f; font-size:11px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase;">
                    Items to prepare
                </td>
            </tr>
            @foreach($items as $item)
                <tr>
                    <td style="padding:8px 20px; color:#2d1432; font-size:14px;">
                        <span style="color:#5f2265; font-weight:700;">{{ $item['quantity'] }}&times;</span> {{ $item['name'] }}
                    </td>
                    <td style="padding:8px 20px; color:#2d1432; font-size:14px; font-weight:600; text-align:right; white-space:nowrap;">
                        {{ $item['total'] }} EGP
                    </td>
                </tr>
            @endforeach
            <tr>
                <td style="padding:14px 20px 16px; border-top:1px solid #efe8f1; color:#5f2265; font-size:15px; font-weight:700;">Order total</td>
                <td style="padding:14px 20px 16px; border-top:1px solid #efe8f1; color:#5f2265; font-size:15px; font-weight:700; text-align:right; white-space:nowrap;">
                    {{ $total }} EGP
                </td>
            </tr>
        </table>
    @endif

    @include('emails.parts.details', ['caption' => 'Settlement', 'rows' => $settlementRows])

    @include('emails.parts.details', ['caption' => 'Reservation', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $boardUrl, 'label' => 'Open the reservations board'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Order reference <strong style="color:#5d5262;">{{ $orderNumber }}</strong>.
    </p>
@endsection
