<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Website settings · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor workspace-page">
@include('filament.workspace-navigation')
<main class="editor-container">
    @include('filament.workspace-back-link')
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
