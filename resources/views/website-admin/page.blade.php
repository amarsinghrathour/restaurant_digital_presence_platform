@php
    $pageErrors = $errors->getBag('page-'.$type->value);
    $pageValue = static function (string $name, mixed $saved = null) use ($pageErrors): string {
        $value = $pageErrors->any() ? old($name, $saved) : $saved;

        return is_scalar($value) ? (string) $value : '';
    };
    $enabled = (bool) $pageValue('enabled', $page?->enabled ?? false);
@endphp
<details class="border rounded-3 p-3" @if ($pageErrors->any()) open @endif>
    <summary class="fw-semibold">{{ $type->label() }} · {{ $page?->enabled ? 'Enabled' : 'Hidden' }}</summary>
    <div class="pt-3">
        @if ($pageErrors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">@foreach ($pageErrors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <form method="post" action="{{ route('website.page', [$restaurant->slug, $type->value]) }}" class="tableleaf-form-grid">
            @csrf
            @method('PUT')
            <label class="form-label">Visibility
                <select class="form-select" name="enabled" required>
                    <option value="0" @selected(! $enabled)>Hidden</option>
                    <option value="1" @selected($enabled)>Enabled</option>
                </select>
            </label>
            <label class="form-label">Navigation order
                <input class="form-control" type="number" name="position" min="0" max="999" required value="{{ $pageValue('position', $page?->position ?? $loop->index) }}">
            </label>
            <label class="form-label tableleaf-form-wide">Page title
                <input class="form-control" name="title" maxlength="120" placeholder="{{ $type->label() }}" value="{{ $pageValue('title', $page?->title) }}">
            </label>
            <label class="form-label tableleaf-form-wide">Page text
                <textarea class="form-control" name="body" rows="6" maxlength="12000">{{ $pageValue('body', $page?->body) }}</textarea>
            </label>
            <div class="tableleaf-form-wide"><button class="btn btn-primary" type="submit">Save {{ $type->label() }} page</button></div>
        </form>
    </div>
</details>
