<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Menu preview</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor workspace-page">
@include('filament.workspace-navigation')
<main class="editor-container">
    @include('filament.workspace-back-link')
    <h1>Check the theme settings</h1>
    <ul role="alert">
        @foreach ($validationErrors as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
</main>
</body>
</html>
