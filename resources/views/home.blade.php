<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Manage your restaurant’s digital menu and share it with a QR code.">
    <title>Tableleaf — QR menus for restaurants</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
</head>
<body class="landing">
<header class="landing-nav">
    <a class="wordmark" href="{{ route('home') }}">Tableleaf</a>
    <nav aria-label="Sign in"><a href="{{ url('/platform/login') }}">Platform admin</a><a href="{{ url('/app/login') }}">Restaurant sign in</a></nav>
</header>
<main class="landing-hero">
    <div>
        <h1>Your menu,<br>ready to scan.</h1>
        <p>Update dishes, prices and availability in one place. Give guests a menu that feels like your restaurant, right on their phones.</p>
        <a class="landing-cta" href="{{ url('/app/login') }}">Open restaurant workspace</a>
        <a class="landing-signup" href="{{ route('restaurant.registration.create') }}">Register your restaurant</a>
    </div>
    <div class="sample-menu" aria-hidden="true">
        <span>THE GREEN ROOM</span>
        <strong>Lunch menu</strong>
        <div><span>Roasted tomato toast</span><span>₹240</span></div>
        <div><span>Herb & lemon salad</span><span>₹320</span></div>
        <div><span>Honey citrus cake</span><span>₹190</span></div>
    </div>
</main>
</body>
</html>
