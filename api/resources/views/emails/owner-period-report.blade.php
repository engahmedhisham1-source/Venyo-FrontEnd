@extends('emails.layout')

@section('title', $title)
@section('kicker', $weekly ? 'Weekly report' : 'Daily report')
@section('preheader', $stats['total'] . ' reservations, ' . $stats['guests'] . ' guests' . ($openCount > 0 ? ', ' . $openCount . ' still open' : '') . '.')

@section('content')
    @include('emails.parts.heading', [
        'title' => $title,
        'intro' => $weekly
            ? 'Here is how your week went, from Sunday to Saturday.'
            : 'Here is how your day went, now that you have closed.',
    ])

    @include('emails.parts.details', [
        'caption' => 'The numbers',
        'rows' => [
            'Reservations' => $stats['total'],
            'Guests (accepted and completed)' => $stats['guests'],
            'Accepted' => $stats['accepted'],
            'Completed' => $stats['completed'],
            'No-show' => $stats['no_show'],
            'Rejected' => $stats['rejected'],
            'Canceled (total)' => $stats['canceled'],
            '- by the guest' => $stats['canceled_by_diner'],
            '- by the restaurant' => $stats['canceled_by_restaurant'],
            '- by the system (no answer in 10 minutes)' => $stats['canceled_by_system'],
            '- not recorded (older bookings)' => $stats['canceled_unknown'],
            'Still waiting for an answer' => $stats['pending'],
        ],
    ])

    @if($openCount > 0)
        @include('emails.parts.banner', [
            'tone' => 'warning',
            'title' => $openCount . ' accepted reservation' . ($openCount > 1 ? 's are' : ' is') . ' still open',
            'text' => 'Please mark each one as <strong>Complete</strong>, <strong>No-show</strong> or <strong>Cancel</strong>, so your numbers stay correct and guests who really came receive their rewards.',
        ])

        @if(count($examples))
            <p style="margin:0 0 12px; color:#2d1432; font-size:14px; line-height:1.7;">
                @foreach($examples as $line)
                    &bull; {{ $line }}<br>
                @endforeach
                @if($openCount > count($examples))
                    &hellip; and {{ $openCount - count($examples) }} more.
                @endif
            </p>
        @endif
    @endif

    @include('emails.parts.button', ['url' => $boardUrl, 'label' => $openCount > 0 ? 'Open the accepted reservations' : 'Open your reservations'])
@endsection
