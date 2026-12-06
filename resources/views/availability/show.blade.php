@php
    $weekdays = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $formatTime = static fn (int $minute): string => sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    $parameters = [$restaurant->slug, $type, $target->id];
@endphp

@extends('layouts.admin')

@section('page_title', $target->name)
@section('page_eyebrow', ucfirst($type).' availability')
@section('page_description', $restaurant->timezone)

@section('content_body')
    <x-admin.card title="Scheduled hours" description="Date overrides replace weekly hours on that date. Weekly hours can span midnight.">
        <div class="list-group list-group-flush">
            @forelse ($windows as $window)
                <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-3 px-0">
                    <div>
                        <strong>{{ $window->local_date ?? $weekdays[$window->iso_weekday] }}</strong>
                        <span class="d-block text-body-secondary">
                            @if ($window->isClosure())
                                Closed all day
                            @else
                                {{ $formatTime($window->starts_at_minute) }}–{{ $formatTime($window->ends_at_minute) }}{{ $window->isOvernight() ? ' next day' : '' }}
                            @endif
                        </span>
                    </div>
                    <form method="post" action="{{ route('availability.destroy', [...$parameters, $window->id]) }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger btn-sm" type="submit">Remove window</button>
                    </form>
                </div>
            @empty
                <p class="tableleaf-empty-state mb-0"><span>Available every day when the {{ $type }} is enabled.</span></p>
            @endforelse
        </div>
    </x-admin.card>

    <x-admin.card title="Add weekly hours">
        <form method="post" action="{{ route('availability.store', $parameters) }}">
            @csrf
            <input type="hidden" name="kind" value="weekly">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label" for="iso-weekday">Day of week</label>
                    <select class="form-select" id="iso-weekday" name="iso_weekday" required>
                        @foreach ($weekdays as $day => $label)
                            <option value="{{ $day }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="weekly-start">Start</label>
                    <input class="form-control" id="weekly-start" type="time" name="starts_at" required>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="weekly-end">End (HH:MM)</label>
                    <input class="form-control" id="weekly-end" type="text" name="ends_at" placeholder="24:00" maxlength="5" required>
                </div>
                <div class="col-12 col-xl-auto">
                    <button class="btn btn-primary" type="submit">Add weekly hours</button>
                </div>
            </div>
        </form>
    </x-admin.card>

    <x-admin.card title="Add date override" description="Use special opening hours or record a full-day closure.">
        <div class="row g-3">
            <div class="col-12 col-xl-7">
                <details class="border rounded-3 p-3">
                    <summary class="fw-semibold">Special opening hours</summary>
                    <form method="post" action="{{ route('availability.store', $parameters) }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="kind" value="opening">
                        <div class="row g-3 align-items-end">
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="opening-date">Date</label>
                                <input class="form-control" id="opening-date" type="date" name="local_date" required>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="opening-start">Start</label>
                                <input class="form-control" id="opening-start" type="time" name="starts_at" required>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="opening-end">End (HH:MM)</label>
                                <input class="form-control" id="opening-end" type="text" name="ends_at" placeholder="24:00" maxlength="5" required>
                            </div>
                            <div class="col-12 col-md-auto">
                                <button class="btn btn-primary" type="submit">Add opening hours</button>
                            </div>
                        </div>
                    </form>
                </details>
            </div>
            <div class="col-12 col-xl-5">
                <details class="border rounded-3 p-3">
                    <summary class="fw-semibold">Full-day closure</summary>
                    <form method="post" action="{{ route('availability.store', $parameters) }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="kind" value="closure">
                        <div class="row g-3 align-items-end">
                            <div class="col-12 col-md">
                                <label class="form-label" for="closure-date">Date</label>
                                <input class="form-control" id="closure-date" type="date" name="local_date" required>
                            </div>
                            <div class="col-12 col-md-auto">
                                <button class="btn btn-outline-danger" type="submit">Add closure</button>
                            </div>
                        </div>
                    </form>
                </details>
            </div>
        </div>
    </x-admin.card>
@endsection
