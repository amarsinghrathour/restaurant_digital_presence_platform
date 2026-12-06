@php
    $pageErrors = $errors->getBag('page-'.$type->value);
    $pageValue = static function (string $name, mixed $saved = null) use ($pageErrors): string {
        $value = $pageErrors->any() ? old($name, $saved) : $saved;

        return is_scalar($value) ? (string) $value : '';
    };
    $enabled = (bool) $pageValue('enabled', $page?->enabled ?? false);
@endphp
<details @if ($pageErrors->any()) open @endif>
    <summary>{{ $type->label() }} · {{ $page?->enabled ? 'Enabled' : 'Hidden' }}</summary>
    <x-workspace.section>
    @if ($pageErrors->any())
        <ul role="alert">
            @foreach ($pageErrors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('website.page', [$restaurant->slug, $type->value]) }}" class="editor-grid">
        @csrf
        @method('PUT')
        <label>Visibility
            <select name="enabled" required>
                <option value="0" @selected(! $enabled)>Hidden</option>
                <option value="1" @selected($enabled)>Enabled</option>
            </select>
        </label>
        <label>Navigation order <input type="number" name="position" min="0" max="999" required value="{{ $pageValue('position', $page?->position ?? $loop->index) }}"></label>
        <label class="editor-wide">Page title <input name="title" maxlength="120" placeholder="{{ $type->label() }}" value="{{ $pageValue('title', $page?->title) }}"></label>
        <label class="editor-wide">Page text <textarea name="body" rows="6" maxlength="12000">{{ $pageValue('body', $page?->body) }}</textarea></label>
        <div class="editor-wide"><button type="submit">Save {{ $type->label() }} page</button></div>
    </form>
    </x-workspace.section>
</details>
