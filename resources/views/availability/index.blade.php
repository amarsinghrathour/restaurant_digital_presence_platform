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
<body>
<main class="menu-body">
    <p><a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Back to workspace</a></p>
    <h1>Availability</h1>
    @include('availability.feedback')

    <section aria-labelledby="timezone-heading">
        <h2 id="timezone-heading">Restaurant time zone</h2>
        <form method="post" action="{{ route('availability.timezone', $restaurant->slug) }}" class="editor-actions">
            @csrf @method('PATCH')
            <label>Time zone
                <input name="timezone" value="{{ old('timezone', $restaurant->timezone) }}" maxlength="64" placeholder="Asia/Kolkata" required>
            </label>
            <button type="submit">Save time zone</button>
        </form>
    </section>

    <section aria-labelledby="menus-heading">
        <h2 id="menus-heading">Menus</h2>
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
    </section>

    <section aria-labelledby="categories-heading">
        <h2 id="categories-heading">Categories</h2>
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
    </section>
</main>
</body>
</html>
