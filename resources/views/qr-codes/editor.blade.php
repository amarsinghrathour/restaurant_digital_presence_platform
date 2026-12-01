@php
    $title = $code->exists ? 'Edit QR code' : 'Create QR code';
    $inputValue = static function (string $field, mixed $stored = null): string {
        $value = old($field, $stored);

        return is_scalar($value) ? (string) $value : '';
    };
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor">
<main class="editor-container">
    <nav class="editor-actions" aria-label="Restaurant settings">
        <a href="{{ route('workspace.qr-codes.index', $restaurant->slug) }}">QR codes</a>
    </nav>
    <h1>{{ $title }}</h1>
    <p>{{ $restaurant->name }}</p>
    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    <section class="editor-card">
        <h2>Destination and appearance</h2>
        <form method="post" action="{{ $code->exists ? route('workspace.qr-codes.update', [$restaurant->slug, $code->id]) : route('workspace.qr-codes.store', $restaurant->slug) }}" class="editor-grid">
            @csrf
            @if ($code->exists) @method('PUT') @endif
            <label>Code name <input name="name" maxlength="100" required value="{{ $inputValue('name', $code->name) }}"></label>
            <label>Destination
                <select name="destination" required>
                    @foreach ($destinations as $destination)
                        <option value="{{ $destination->value }}" @selected($inputValue('destination', $code->destination->value) === $destination->value)>{{ $destination->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label>Specific menu <small>For specific menu and table codes</small>
                <select name="menu_id">
                    <option value="">Default menu</option>
                    @foreach ($menus as $menu)
                        <option value="{{ $menu->id }}" @selected($inputValue('menu_id', $code->menu_id) === (string) $menu->id)>{{ $menu->name }}{{ $menu->enabled ? '' : ' (disabled)' }}</option>
                    @endforeach
                </select>
            </label>
            <label>Category <small>For category codes</small>
                <select name="menu_category_id">
                    <option value="">Choose a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($inputValue('menu_category_id', $code->menu_category_id) === (string) $category->id)>{{ $category->menu?->name }} · {{ $category->name }}{{ $category->enabled ? '' : ' (disabled)' }}</option>
                    @endforeach
                </select>
            </label>
            <label>Table label <small>For table codes</small><input name="table_label" maxlength="80" value="{{ $inputValue('table_label', $code->table_label) }}"></label>
            <label>Foreground color
                <input name="foreground" type="color" required value="{{ $inputValue('foreground', $code->foreground) }}">
            </label>
            <label>Background color
                <input name="background" type="color" required value="{{ $inputValue('background', $code->background) }}">
            </label>
            <label>Restaurant logo
                <select name="use_logo" required>
                    <option value="0" @selected($inputValue('use_logo', (int) $code->use_logo) === '0')>No logo</option>
                    <option value="1" @disabled(! $hasLogo) @selected($hasLogo && $inputValue('use_logo', (int) $code->use_logo) === '1')>Include website logo</option>
                </select>
                @if (! $hasLogo) <small>Upload a logo to enable this option.</small> @endif
            </label>
            <div class="editor-wide"><button type="submit">Save QR code</button></div>
        </form>
    </section>
    @if ($code->exists)
        <section class="editor-card">
            <h2>Replace QR link</h2>
            <p>Regenerating expires the previous link. Replace any printed QR codes that use it.</p>
            <form method="post" action="{{ route('workspace.qr-codes.regenerate', [$restaurant->slug, $code->id]) }}">
                @csrf
                <button type="submit">Regenerate QR link</button>
            </form>
        </section>
    @endif
</main>
</body>
</html>
