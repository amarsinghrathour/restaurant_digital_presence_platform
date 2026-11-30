<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Tableleaf</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    <style>
        .registration { max-width: 34rem; margin: 3rem auto; padding: clamp(1.25rem, 5vw, 2rem); background: white; border-radius: .75rem; }
        .registration h1 { margin-bottom: 1rem; }
        .registration form { margin-top: 1.25rem; grid-template-columns: 1fr; }
        .registration .landing-cta { width: fit-content; margin-top: 0; font: inherit; font-weight: 650; cursor: pointer; border: 0; }
        .registration .notice { margin-top: 1rem; }
    </style>
</head>
<body class="landing">
    <header class="landing-nav">
        <a class="wordmark" href="{{ route('home') }}">Tableleaf</a>
        <a href="{{ route('filament.restaurant.auth.login') }}">Sign in</a>
    </header>

    <main class="registration">
        @yield('content')
    </main>
</body>
</html>
