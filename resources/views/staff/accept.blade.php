<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Staff invitation | Tableleaf</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body>
<main>
    <h1>Join {{ $invitation->restaurant->name }}</h1>
    <p>{{ $invitation->email }} was invited as {{ str($invitation->role->value)->headline() }}.</p>
    @if ($errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <form method="post" action="{{ route('staff.invitation.accept', $token) }}" class="editor-grid">
        @csrf
        @if (! $signedIn)
            @if (! $hasAccount)
                <label>Name <input type="text" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="255" required></label>
            @endif
            <label>{{ $hasAccount ? 'Account password' : 'Choose a password' }}
                <input type="password" name="password" autocomplete="{{ $hasAccount ? 'current-password' : 'new-password' }}" required>
            </label>
            @if (! $hasAccount)
                <label>Confirm password <input type="password" name="password_confirmation" autocomplete="new-password" required></label>
            @endif
        @endif
        <div class="editor-wide"><button type="submit">Accept invitation</button></div>
    </form>
</main>
</body>
</html>
