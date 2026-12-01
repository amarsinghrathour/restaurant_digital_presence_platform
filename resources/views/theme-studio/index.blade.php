<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Theme studio · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme-studio.css') }}">
    <script src="{{ asset('js/theme-studio.js') }}" defer></script>
</head>
<body class="standalone-editor">
<main class="editor-container theme-studio" data-theme-studio data-palettes="{{ json_encode($paletteDefaults, JSON_THROW_ON_ERROR) }}">
    <nav class="editor-actions" aria-label="Restaurant settings">
        <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Restaurant workspace</a>
        @if ($restaurant->published_at)
            <a href="{{ route('menu.show', $restaurant->slug) }}">View published menu</a>
        @endif
    </nav>
    <header class="studio-heading">
        <div>
            <h1>Theme studio</h1>
            <p>{{ $restaurant->name }}</p>
        </div>
        <p>{{ $restaurant->published_at ? 'Published' : 'Unpublished' }}</p>
    </header>

    @if (session('status'))
        <p class="studio-feedback" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="studio-feedback" role="alert">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="studio-workbench">
        <form method="post" class="editor-card studio-settings" action="{{ route('theme-studio.save', $restaurant->slug) }}" data-studio-form>
            @csrf
            <input type="hidden" name="revision" value="{{ $restaurant->theme_revision }}">
            <fieldset class="editor-grid">
                <legend>Preset and layout</legend>
                <label>Preset
                    <select name="preset" required>
                        @foreach ($presets as $key => $preset)
                            <option value="{{ $key }}" @selected($fieldValues['preset'] === $key)>{{ $preset['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach ($settings as $field => $caption)
                    <label>{{ $caption }}
                        <select name="{{ $field }}">
                            <option value="">Use preset</option>
                            @foreach ($choices[$field] as $value => $label)
                                <option value="{{ $value }}" @selected(($fieldValues[$field] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </fieldset>
            <fieldset class="editor-grid">
                <legend>Colors</legend>
                @foreach ($colors as $field => $caption)
                    <div class="studio-color">
                        <label>{{ $caption }}
                            <input name="{{ $field }}" value="{{ $fieldValues[$field] ?? '' }}"
                                pattern="#[a-fA-F0-9]{6}" maxlength="7"
                                placeholder="{{ $paletteDefaults[$fieldValues['preset']][$field] ?? '' }}"
                                data-color-value="{{ $field }}">
                        </label>
                        <input type="color" aria-label="Choose {{ strtolower($caption) }} color" data-color-picker="{{ $field }}" hidden>
                    </div>
                @endforeach
                <small class="editor-wide">Clear a color to use the preset value.</small>
            </fieldset>
            <fieldset class="editor-grid">
                <legend>Content display</legend>
                @foreach ($visibility as $field => $caption)
                    <label>{{ $caption }}
                        <select name="{{ $field }}">
                            <option value="">Use preset</option>
                            <option value="1" @selected(($fieldValues[$field] ?? '') === '1')>Show</option>
                            <option value="0" @selected(($fieldValues[$field] ?? '') === '0')>Hide</option>
                        </select>
                    </label>
                @endforeach
                <label class="editor-wide">Restaurant introduction
                    <textarea name="description" rows="4" maxlength="1000">{{ $fieldValues['description'] ?? '' }}</textarea>
                </label>
            </fieldset>
            <div class="editor-actions studio-form-actions">
                <button type="submit" formaction="{{ route('theme-studio.preview', $restaurant->slug) }}"
                    formtarget="restaurant-theme-preview" data-preview-submit>Refresh preview</button>
                <button type="submit" name="intent" value="draft">Save draft</button>
                <button class="studio-primary" type="submit" name="intent" value="publish">Publish theme</button>
            </div>
        </form>

        <section class="editor-card studio-preview" aria-labelledby="studio-preview-label">
            <header class="studio-preview-header">
                <h2 id="studio-preview-label">Menu preview</h2>
                <div class="editor-actions" role="group" aria-label="Preview screen size" data-size-controls hidden>
                    <button type="button" aria-pressed="true" data-preview-size="mobile">Mobile</button>
                    <button type="button" aria-pressed="false" data-preview-size="desktop">Desktop</button>
                </div>
            </header>
            <div class="studio-preview-viewport" data-preview-viewport data-mode="mobile">
                <iframe class="studio-preview-frame" title="{{ $restaurant->name }} menu preview" name="restaurant-theme-preview"
                    sandbox="allow-same-origin" referrerpolicy="no-referrer" data-preview-frame></iframe>
            </div>
        </section>
    </div>

    <section class="editor-card studio-history">
        <h2>Published history</h2>
        @if ($history->isEmpty())
            <p>No themes have been published yet.</p>
        @else
            <ol>
                @foreach ($history as $publication)
                    <li>
                        <div>
                            <strong>Revision {{ $publication->revision }}</strong>
                            <span>{{ \App\Domain\Themes\MenuTheme::resolve($publication->configuration)['label'] }}</span>
                            <time datetime="{{ $publication->created_at->toAtomString() }}">{{ $publication->created_at->format('j M Y, H:i T') }}</time>
                            @if ($publication->publisher)<span>{{ $publication->publisher->name }}</span>@endif
                            @if ($publication->restored_from_id)<span>Restored from history</span>@endif
                        </div>
                        @if ($publication->revision === $publishedRevision)
                            <span>Published</span>
                        @else
                            <form method="post" action="{{ route('theme-studio.rollback', [$restaurant->slug, $publication->id]) }}">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $restaurant->theme_revision }}">
                                <button type="submit" aria-label="Restore revision {{ $publication->revision }} and publish">Restore and publish</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if ($history->hasPages())
                <nav class="editor-actions" aria-label="Published history pages">
                    @if ($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}">Newer</a>@endif
                    @if ($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}">Older</a>@endif
                </nav>
            @endif
        @endif
    </section>
</main>
</body>
</html>
