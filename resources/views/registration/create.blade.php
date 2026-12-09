@extends('registration.layout')

@section('title', 'Register your restaurant')

@section('content')
    <h1>Register your restaurant</h1>
    <p>Verify your email to create a restaurant workspace.</p>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    @include('registration.errors')

    <form class="editor-grid" method="post" action="{{ route('restaurant.registration.store') }}">
        @csrf

        <label>
            Restaurant name
            <input name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="organization">
        </label>

        <label>
            Menu URL name
            <small id="slug-hint">Use lowercase letters, numbers and single hyphens. For example, green-room.</small>
            <input name="slug" value="{{ old('slug', $suggestedSlug ?? '') }}" required maxlength="100" aria-describedby="slug-hint"
                autocomplete="off" spellcheck="false" autocapitalize="none">
        </label>

        <label>
            Your name
            <input name="owner_name" value="{{ old('owner_name') }}" required maxlength="255" autocomplete="name">
        </label>

        <label>
            Email address
            <input type="email" name="owner_email" value="{{ old('owner_email') }}" required maxlength="255" autocomplete="email">
        </label>

        <button class="landing-cta" type="submit">Send verification email</button>
    </form>
@endsection
