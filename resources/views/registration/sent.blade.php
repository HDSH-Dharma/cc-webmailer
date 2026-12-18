@extends('layouts.app')

@section('title', config('concert.send_email') ? 'Check your inbox' : 'Registration complete')

@section('content')
    <div class="notice">
        @if (config('concert.send_email'))
            <h2>Check your inbox</h2>
            <p>Your registration is in. The booking details were sent to <strong>{{ $email }}</strong>.</p>
        @else
            <h2>Registration complete</h2>
            <p>Your booking for <strong>{{ $email }}</strong> is saved and confirmed. Email delivery is switched off, so no email is sent.</p>
        @endif
    </div>

    @if ($bookingCode)
        <div class="details">
            <div class="row last">
                <span class="label">Booking code</span>
                <h3>{{ $bookingCode }}</h3>
            </div>
        </div>
    @endif

    @if (config('concert.send_email'))
    <div class="notice">
        <p>Open the email and press <strong>Confirm My Registration</strong> within
            {{ config('concert.confirm_days') }} days, or the tickets are released.</p>
        <p class="hint">No email after a few minutes? Look in Spam or Junk.</p>
    </div>
    @endif

    <a href="{{ route('registration.create') }}" class="button solid">Register another booking</a>
@endsection
