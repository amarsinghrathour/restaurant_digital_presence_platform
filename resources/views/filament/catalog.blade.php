<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Menus · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor">
<main class="editor-container">
    <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Restaurant workspace</a>
    <h1>Menus for {{ $restaurant->name }}</h1>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if ($errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <section class="editor-card">
        <h2>Add a menu</h2>
        @include('filament.menu-form', ['menu' => null])
    </section>
    @foreach ($menus as $menu)
        <section class="editor-card">
            <h2>{{ $menu->name }} @if ($menu->is_default)<small>· Default</small>@endif</h2>
            @include('filament.menu-form', ['menu' => $menu])
            @unless ($menu->is_default)
                <form method="post" action="{{ route('workspace.catalog.default', [$restaurant->slug, $menu->id]) }}">
                    @csrf
                    <button type="submit">Set as default</button>
                </form>
            @endunless
            <h3>Categories</h3>
            <form class="editor-actions" method="post" action="{{ route('workspace.category', $restaurant->slug) }}">
                @csrf
                <input type="hidden" name="return_to" value="catalog">
                <input type="hidden" name="menu_id" value="{{ $menu->id }}">
                <input type="hidden" name="enabled" value="1">
                <input type="hidden" name="position" value="0">
                <label>Category name<input name="name" required maxlength="100"></label>
                <button type="submit">Add category</button>
            </form>
            @foreach ($menu->categories as $category)
                <details class="record-list">
                    <summary>{{ $category->name }} · {{ $category->placedItems->count() }} dishes</summary>
                    <ul>
                        @foreach ($category->placedItems as $dish)
                            <li class="editor-actions">
                                <span>{{ $dish->name }}</span>
                                @if ($dish->menu_category_id !== $category->id)
                                    <form method="post" action="{{ route('workspace.catalog.remove', [$restaurant->slug, $category->id, $dish->id]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit">Remove from category</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($dishes->isNotEmpty())
                        <form method="post" action="{{ route('workspace.catalog.place', [$restaurant->slug, $category->id]) }}" class="editor-actions">
                            @csrf
                            <label>Dish<select name="dish" required>
                                @foreach ($dishes as $dish)<option value="{{ $dish->id }}">{{ $dish->name }}</option>@endforeach
                            </select></label>
                            <label>Position<input name="position" type="number" value="0" min="0" max="100000" required></label>
                            <button type="submit">Save placement</button>
                        </form>
                    @endif
                </details>
            @endforeach
        </section>
    @endforeach
</main>
</body>
</html>
