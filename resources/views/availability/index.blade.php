<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Availability | {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="workspace-page">
@include('filament.workspace-navigation')
<main class="workspace-page-content">
    @include('filament.workspace-back-link')
    <x-workspace.page-header eyebrow="Menu operations" title="Availability" description="Set the times your menus and categories are available to guests." />
    <x-workspace.feedback />

    <x-workspace.section title="Restaurant time zone" description="Schedules use the restaurant’s local time zone." id="timezone">
        <form method="post" action="{{ route('availability.timezone', $restaurant->slug) }}" class="editor-actions">
            @csrf @method('PATCH')
            <label>Time zone
                <input name="timezone" value="{{ old('timezone', $restaurant->timezone) }}" maxlength="64" placeholder="Asia/Kolkata" required>
            </label>
            <button type="submit">Save time zone</button>
        </form>
    </x-workspace.section>

    <x-workspace.section title="Menus" description="Review the schedule state or open a menu to edit its hours." id="menus">
        <ul class="record-list">
            @forelse ($menuList as $menu)
                <li>
                    <a href="{{ route('availability.show', [$restaurant->slug, 'menu', $menu->id]) }}">{{ $menu->name }}</a>
                    · {{ $availableNow['menu:'.$menu->id] ? 'Within scheduled hours' : 'Outside scheduled hours' }}
                </li>
            @empty
                <li>No menus to schedule.</li>
            @endforelse
        </ul>
    </x-workspace.section>

    <x-workspace.section title="Categories" description="Category hours can override their parent menu schedule." id="categories">
        <ul class="record-list">
            @forelse ($categoryList as $category)
                <li>
                    <a href="{{ route('availability.show', [$restaurant->slug, 'category', $category->id]) }}">{{ $category->name }}</a>
                    @if ($menuName = $menuNames->get($category->menu_id))
                        <span>({{ $menuName }})</span>
                    @endif
                    · {{ $availableNow['category:'.$category->id] ? 'Within scheduled hours' : 'Outside scheduled hours' }}
                </li>
            @empty
                <li>No categories to schedule.</li>
            @endforelse
        </ul>
    </x-workspace.section>
</main>
</body>
</html>
