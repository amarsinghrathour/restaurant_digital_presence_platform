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
    <x-workspace.page-header eyebrow="Menu preview" title="Check the theme settings"
        description="Correct these settings before refreshing the preview." />
    <x-workspace.section>
        <ul role="alert">
            @foreach ($validationErrors as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </x-workspace.section>
</main>
</body>
</html>
