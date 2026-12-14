@extends('emails.layout')

@section('title', 'Your booking was marked as cancelled')
@section('kicker', 'Booking cancelled')
@section('preheader', $restaurantName . ' marked your booking as cancelled at your request.')

@section('content')
    @include('emails.parts.heading', [
        'title' => 'Your booking was marked as cancelled',
        'intro' => 'Hi ' . e($userName) . ', ' . e($restaurantName) . ' told us you let them know you could not come, so your booking was marked as cancelled at your request.',
    ])

    @include('emails.parts.banner', [
        'tone' => 'danger',
        'title' => 'If this is wrong, please tell us',
        'text' => 'If you did not cancel this booking, please write to support@venyo.site and we will look into it.',
    ])

    @include('emails.parts.details', ['caption' => 'Your booking', 'rows' => $rows])

    @include('emails.parts.button', ['url' => $browseUrl, 'label' => 'Book another table'])
@endsection
