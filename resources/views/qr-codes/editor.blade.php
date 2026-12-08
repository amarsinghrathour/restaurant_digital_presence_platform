@php
    $title = $code->exists ? 'Edit QR code' : 'Create QR code';
    $inputValue = static function (string $field, mixed $stored = null): string {
        $value = old($field, $stored);

        return is_scalar($value) ? (string) $value : '';
    };
@endphp

@extends('layouts.admin')

@section('page_title', $title)
@section('page_eyebrow', 'Guests and QR')
@section('page_description', $restaurant->name)

@section('content_body')
    <x-admin.card title="Destination and appearance" description="Choose where this code sends guests and how the printed code looks.">
        <form method="post" action="{{ $code->exists ? route('workspace.qr-codes.update', [$restaurant->slug, $code->id]) : route('workspace.qr-codes.store', $restaurant->slug) }}">
            @csrf
            @if ($code->exists) @method('PUT') @endif
            <div class="tableleaf-form-grid">
                <div>
                    <label class="form-label" for="name">Code name</label>
                    <input class="form-control" id="name" name="name" maxlength="100" required value="{{ $inputValue('name', $code->name) }}">
                </div>
                <div>
                    <label class="form-label" for="destination">Destination</label>
                    <select class="form-select" id="destination" name="destination" required>
                        @foreach ($destinations as $destination)
                            <option value="{{ $destination->value }}" @selected($inputValue('destination', $code->destination->value) === $destination->value)>{{ $destination->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="menu_id">Specific menu</label>
                    <select class="form-select" id="menu_id" name="menu_id">
                        <option value="">Default menu</option>
                        @foreach ($menus as $menu)
                            <option value="{{ $menu->id }}" @selected($inputValue('menu_id', $code->menu_id) === (string) $menu->id)>{{ $menu->name }}{{ $menu->enabled ? '' : ' (disabled)' }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Used for specific menu and table codes.</div>
                </div>
                <div>
                    <label class="form-label" for="menu_category_id">Category</label>
                    <select class="form-select" id="menu_category_id" name="menu_category_id">
                        <option value="">Choose a category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($inputValue('menu_category_id', $code->menu_category_id) === (string) $category->id)>{{ $category->menu?->name }} · {{ $category->name }}{{ $category->enabled ? '' : ' (disabled)' }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Used for category codes.</div>
                </div>
                <div>
                    <label class="form-label" for="table_id">Dining table</label>
                    <select class="form-select" id="table_id" name="table_id">
                        <option value="">Choose a table</option>
                        @foreach ($tables as $table)
                            <option value="{{ $table->id }}" @selected($inputValue('table_id', $code->table_id) === (string) $table->id)>{{ $table->name }}{{ $table->active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Table destinations use a managed table. Create or activate tables in Dining tables first.</div>
                </div>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="foreground">Foreground color</label>
                        <input class="form-control form-control-color w-100" id="foreground" name="foreground" type="color" required value="{{ $inputValue('foreground', $code->foreground) }}">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="background">Background color</label>
                        <input class="form-control form-control-color w-100" id="background" name="background" type="color" required value="{{ $inputValue('background', $code->background) }}">
                    </div>
                </div>
                <div>
                    <label class="form-label" for="use_logo">Restaurant logo</label>
                    <select class="form-select" id="use_logo" name="use_logo" required>
                        <option value="0" @selected($inputValue('use_logo', (int) $code->use_logo) === '0')>No logo</option>
                        <option value="1" @disabled(! $hasLogo) @selected($hasLogo && $inputValue('use_logo', (int) $code->use_logo) === '1')>Include website logo</option>
                    </select>
                    @if (! $hasLogo)
                        <div class="form-text">Upload a logo to enable this option.</div>
                    @endif
                </div>
            </div>
            <div class="tableleaf-form-actions">
                <button class="btn btn-primary" type="submit">Save QR code</button>
                <a class="btn btn-outline-secondary" href="{{ route('workspace.qr-codes.index', $restaurant->slug) }}">Cancel</a>
            </div>
        </form>
    </x-admin.card>

    @if ($code->exists)
        <x-admin.card title="Replace QR link" description="Regenerating expires the previous link. Replace any printed QR codes that use it.">
            <form method="post" action="{{ route('workspace.qr-codes.regenerate', [$restaurant->slug, $code->id]) }}">
                @csrf
                <button class="btn btn-outline-danger" type="submit">Regenerate QR link</button>
            </form>
        </x-admin.card>
    @endif
@endsection
