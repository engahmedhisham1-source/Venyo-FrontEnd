@extends('emails.layout')

@section('title', 'Your pre-order is confirmed')
@section('kicker', 'Pre-order confirmed')
@section('preheader', 'Payment received. ' . $restaurantName . ' will have your order ready.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Payment received &mdash; your pre-order is confirmed',
        'intro' => 'Hi ' . e($userName) . ', ' . e($restaurantName) . ' has your order and will start preparing it for your arrival.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'success',
        'title' => 'Deposit paid: ' . $onlineAmount . ' EGP',
        'text' => 'The remaining <strong>' . $remainingAmount . ' EGP</strong> is paid at the restaurant. Your deposit is deducted from the final bill.',
    ])

    @if(count($items))
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
            style="margin:0 0 26px; background:#faf7fb; border:1px solid #efe8f1; border-radius:12px;">
            <tr>
                <td colspan="2" style="padding:14px 20px 4px; color:#8a7d8f; font-size:11px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase;">
                    Your order
                </td>
            </tr>
            @foreach($items as $item)
                <tr>
                    <td style="padding:8px 20px; color:#2d1432; font-size:14px;">
                        <span style="color:#8a7d8f; font-weight:600;">{{ $item['quantity'] }}&times;</span> {{ $item['name'] }}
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

    @include('emails.parts.details', ['caption' => 'Payment breakdown', 'rows' => $paymentRows])

    @include('emails.parts.details', ['caption' => 'Reservation', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $detailsUrl, 'label' => 'View reservation & order'])

    <p style="margin:0; color:#8a7d8f; font-size:13px; line-height:1.7;">
        Keep this email as your receipt. Order reference <strong style="color:#5d5262;">{{ $orderNumber }}</strong>.
    </p>
@endsection
