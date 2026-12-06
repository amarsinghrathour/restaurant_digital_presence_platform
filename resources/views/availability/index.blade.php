@extends('layouts.admin')

@section('page_title', 'Availability')
@section('page_eyebrow', 'Menu operations')
@section('page_description', 'Set the times your menus and categories are available to guests.')

@section('content_body')
    <x-admin.card title="Restaurant time zone" description="Schedules use the restaurant’s local time zone.">
        <form method="post" action="{{ route('availability.timezone', $restaurant->slug) }}">
            @csrf
            @method('PATCH')
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-7 col-xl-5">
                    <label class="form-label" for="timezone">Time zone</label>
                    <input class="form-control" id="timezone" name="timezone" value="{{ old('timezone', $restaurant->timezone) }}" maxlength="64" placeholder="Asia/Kolkata" required>
                </div>
                <div class="col-12 col-md-auto">
                    <button class="btn btn-primary" type="submit">Save time zone</button>
                </div>
            </div>
        </form>
    </x-admin.card>

    <x-admin.card title="Menus" description="Review the schedule state or open a menu to edit its hours.">
        <div class="list-group list-group-flush">
            @forelse ($menuList as $menu)
                <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 px-0">
                    <a href="{{ route('availability.show', [$restaurant->slug, 'menu', $menu->id]) }}" class="fw-semibold">{{ $menu->name }}</a>
                    <span class="badge {{ $availableNow['menu:'.$menu->id] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $availableNow['menu:'.$menu->id] ? 'Within scheduled hours' : 'Outside scheduled hours' }}</span>
                </div>
            @empty
                <p class="tableleaf-empty-state mb-0"><span>No menus to schedule.</span></p>
            @endforelse
        </div>
    </x-admin.card>

    <x-admin.card title="Categories" description="Category hours can override their parent menu schedule.">
        <div class="list-group list-group-flush">
            @forelse ($categoryList as $category)
                <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 px-0">
                    <div>
                        <a href="{{ route('availability.show', [$restaurant->slug, 'category', $category->id]) }}" class="fw-semibold">{{ $category->name }}</a>
                        @if ($menuName = $menuNames->get($category->menu_id))
                            <span class="text-body-secondary">({{ $menuName }})</span>
                        @endif
                    </div>
                    <span class="badge {{ $availableNow['category:'.$category->id] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $availableNow['category:'.$category->id] ? 'Within scheduled hours' : 'Outside scheduled hours' }}</span>
                </div>
            @empty
                <p class="tableleaf-empty-state mb-0"><span>No categories to schedule.</span></p>
            @endforelse
        </div>
    </x-admin.card>
@endsection
