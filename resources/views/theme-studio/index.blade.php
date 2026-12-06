@extends('layouts.admin')

@section('page_title', 'Restaurant identity')
@section('page_eyebrow', 'Theme studio')
@section('page_description', 'Shape your restaurant’s public home page and menu experience.')

@push('admin_css')
    <link rel="stylesheet" href="{{ asset('css/theme-studio.css') }}?v={{ filemtime(public_path('css/theme-studio.css')) }}">
@endpush

@push('admin_js')
    <script src="{{ asset('js/theme-studio.js') }}?v={{ filemtime(public_path('js/theme-studio.js')) }}" defer></script>
@endpush

@section('content_body')
<div class="theme-studio" data-theme-studio data-palettes="{{ json_encode($paletteDefaults, JSON_THROW_ON_ERROR) }}">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <span class="badge {{ $restaurant->published_at ? 'text-bg-success' : 'text-bg-secondary' }}">
            {{ $restaurant->published_at ? 'Published' : 'Unpublished' }}
        </span>
    </div>

    <div class="studio-workbench">
        <x-admin.card title="Preset and layout" class="studio-settings">
            <form method="post" action="{{ route('theme-studio.save', $restaurant->slug) }}" data-studio-form>
                @csrf
                <input type="hidden" name="revision" value="{{ $restaurant->theme_revision }}">
                <fieldset class="editor-grid mb-3">
                    <legend class="visually-hidden">Preset and layout</legend>
                    <label class="form-label">Preset
                        <select class="form-select" name="preset" required>
                            @foreach ($presets as $key => $preset)
                                <option value="{{ $key }}" @selected($fieldValues['preset'] === $key)>{{ $preset['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach ($settings as $field => $caption)
                        <label class="form-label">{{ $caption }}
                            <select class="form-select" name="{{ $field }}">
                                <option value="">Use preset</option>
                                @foreach ($choices[$field] as $value => $label)
                                    <option value="{{ $value }}" @selected(($fieldValues[$field] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </fieldset>
                <fieldset class="home-section-editor mb-3">
                    <legend class="h6">Home page sections</legend>
                    <p class="text-body-secondary small mb-3">Choose what guests see, then move sections into the order that tells your story.</p>
                    <input type="hidden" name="home_sections_present" value="1">
                    <ol class="studio-section-list" data-home-section-list>
                        @foreach ($homeSections as $sectionId => $section)
                            <li class="studio-section-row" data-home-section-row>
                                <label class="studio-section-choice">
                                    <input class="form-check-input" type="checkbox" name="home_sections[]" value="{{ $sectionId }}"
                                        @checked(in_array($sectionId, $fieldValues['home_sections'], true))>
                                    <span><strong>{{ $section['label'] }}</strong><small>{{ $section['hint'] }}</small></span>
                                </label>
                                <span class="studio-section-controls" role="group" aria-label="Reorder {{ strtolower($section['label']) }} section">
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-section-move="up" aria-label="Move {{ strtolower($section['label']) }} up">↑</button>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-section-move="down" aria-label="Move {{ strtolower($section['label']) }} down">↓</button>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="visually-hidden" data-section-order-status aria-live="polite" aria-atomic="true"></p>
                </fieldset>
                <fieldset class="editor-grid mb-3">
                    <legend class="h6">Colors</legend>
                    @foreach ($colors as $field => $caption)
                        <div class="studio-color">
                            <label class="form-label">{{ $caption }}
                                <input class="form-control" name="{{ $field }}" value="{{ $fieldValues[$field] ?? '' }}"
                                    pattern="#[a-fA-F0-9]{6}" maxlength="7"
                                    placeholder="{{ $paletteDefaults[$fieldValues['preset']][$field] ?? '' }}"
                                    data-color-value="{{ $field }}">
                            </label>
                            <input class="form-control form-control-color" type="color" aria-label="Choose {{ strtolower($caption) }} color" data-color-picker="{{ $field }}" hidden>
                        </div>
                    @endforeach
                    <small class="text-body-secondary editor-wide">Clear a color to use the preset value.</small>
                </fieldset>
                <fieldset class="editor-grid mb-3">
                    <legend class="h6">Content display</legend>
                    @foreach ($visibility as $field => $caption)
                        <label class="form-label">{{ $caption }}
                            <select class="form-select" name="{{ $field }}">
                                <option value="">Use preset</option>
                                <option value="1" @selected(($fieldValues[$field] ?? '') === '1')>Show</option>
                                <option value="0" @selected(($fieldValues[$field] ?? '') === '0')>Hide</option>
                            </select>
                        </label>
                    @endforeach
                    <label class="form-label editor-wide">Restaurant introduction
                        <textarea class="form-control" name="description" rows="4" maxlength="1000">{{ $fieldValues['description'] ?? '' }}</textarea>
                    </label>
                </fieldset>
                <div class="tableleaf-actions mt-3">
                    <button class="btn btn-outline-primary" type="submit" formaction="{{ route('theme-studio.preview', $restaurant->slug) }}"
                        formtarget="restaurant-theme-preview" data-preview-submit>Refresh preview</button>
                    <button class="btn btn-outline-secondary" type="submit" name="intent" value="draft">Save draft</button>
                    <button class="btn btn-primary" type="submit" name="intent" value="publish">Publish theme</button>
                </div>
            </form>
        </x-admin.card>

        <x-admin.card title="Restaurant home preview" class="studio-preview">
            <x-slot:header>
                <div class="editor-actions" role="group" aria-label="Preview screen size" data-size-controls hidden>
                    <button class="btn btn-sm btn-outline-secondary" type="button" aria-pressed="true" data-preview-size="mobile">Mobile</button>
                    <button class="btn btn-sm btn-outline-secondary" type="button" aria-pressed="false" data-preview-size="desktop">Desktop</button>
                </div>
            </x-slot:header>
            <div class="studio-preview-viewport" data-preview-viewport data-mode="mobile">
                <iframe class="studio-preview-frame" title="{{ $restaurant->name }} home page preview" name="restaurant-theme-preview"
                    sandbox="allow-same-origin" referrerpolicy="no-referrer" data-preview-frame></iframe>
            </div>
        </x-admin.card>
    </div>

    <x-admin.card title="Published history" class="studio-history">
        @if ($history->isEmpty())
            <div class="tableleaf-empty-state"><p>No themes have been published yet.</p></div>
        @else
            <ol class="list-unstyled mb-0">
                @foreach ($history as $publication)
                    <li class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 border-bottom">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <strong>Revision {{ $publication->revision }}</strong>
                            <span>{{ \App\Domain\Themes\MenuTheme::resolve($publication->configuration)['label'] }}</span>
                            <time class="text-body-secondary" datetime="{{ $publication->created_at->toAtomString() }}">{{ $publication->created_at->format('j M Y, H:i T') }}</time>
                            @if ($publication->publisher)<span class="text-body-secondary">{{ $publication->publisher->name }}</span>@endif
                            @if ($publication->restored_from_id)<span class="badge text-bg-info">Restored from history</span>@endif
                        </div>
                        @if ($publication->revision === $publishedRevision)
                            <span class="badge text-bg-success">Published</span>
                        @else
                            <form method="post" action="{{ route('theme-studio.rollback', [$restaurant->slug, $publication->id]) }}">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $restaurant->theme_revision }}">
                                <button class="btn btn-sm btn-outline-primary" type="submit" aria-label="Restore revision {{ $publication->revision }} and publish">Restore and publish</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if ($history->hasPages())
                <nav class="tableleaf-actions mt-3" aria-label="Published history pages">
                    @if ($history->previousPageUrl())<a class="btn btn-outline-secondary" href="{{ $history->previousPageUrl() }}">Newer</a>@endif
                    @if ($history->nextPageUrl())<a class="btn btn-outline-secondary" href="{{ $history->nextPageUrl() }}">Older</a>@endif
                </nav>
            @endif
        @endif
    </x-admin.card>
</div>
@endsection
