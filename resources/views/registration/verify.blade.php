@extends('registration.layout')

@section('title', 'Complete your registration')

@section('content')
    <h1>Complete your registration</h1>
    <p>Choose a password for the {{ $restaurantName }} workspace.</p>

    @include('registration.errors')

    <form class="editor-grid" method="post" action="{{ $confirmationUrl }}">
        @csrf

        <label>
            Password
            <small id="password-hint">Use at least 12 characters.</small>
            <input type="password" name="password" required minlength="12" maxlength="72"
                autocomplete="new-password" aria-describedby="password-hint">
        </label>

        <label>
            Confirm password
            <input type="password" name="password_confirmation" required minlength="12" maxlength="72" autocomplete="new-password">
        </label>

        <button class="landing-cta" type="submit">Create workspace</button>
    </form>
@endsection
