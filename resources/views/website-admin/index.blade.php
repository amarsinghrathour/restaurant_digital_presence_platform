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
    <x-workspace.page-header eyebrow="Restaurant website" title="Website settings"
        description="Manage public pages and contact details for {{ $restaurant->name }}." />
    <x-workspace.feedback />
    @include('website-admin.profile')
    <x-workspace.section title="Website pages" description="Enable the pages guests can visit and set their order in the website navigation.">
        @foreach ($pageTypes as $type)
            @include('website-admin.page', ['type' => $type, 'page' => $pages->get($type->value)])
        @endforeach
    </x-workspace.section>
</main>
</body>
</html>
