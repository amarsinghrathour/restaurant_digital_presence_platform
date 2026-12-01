<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Website settings · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor">
<main class="editor-container">
    <nav class="editor-actions" aria-label="Restaurant settings">
        <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Restaurant workspace</a>
        <a href="{{ route('restaurant-domains.index', $restaurant->slug) }}">Custom domains</a>
        @if ($restaurant->published_at)
            <a href="{{ route('menu.show', [$restaurant->slug, 'menu']) }}">View public menu</a>
        @endif
    </nav>
    <h1>Website settings</h1>
    <p>{{ $restaurant->name }}</p>
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    @include('website-admin.profile')
    <section>
        <h2>Website pages</h2>
        <p>Enable the pages guests can visit and set their order in the website navigation.</p>
        @foreach ($pageTypes as $type)
            @include('website-admin.page', ['type' => $type, 'page' => $pages->get($type->value)])
        @endforeach
    </section>
</main>
</body>
</html>
