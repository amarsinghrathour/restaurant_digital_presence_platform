@php
    $weekdays = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $formatTime = static fn (int $minute): string => sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    $parameters = [$restaurant->slug, $type, $target->id];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $target->name }} availability | {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="workspace-page">
@include('filament.workspace-navigation')
<main class="workspace-page-content">
    @include('filament.workspace-back-link')
    <x-workspace.page-header eyebrow="{{ ucfirst($type) }} availability" :title="$target->name" :description="$restaurant->timezone" />
    <x-workspace.feedback />

    <x-workspace.section title="Scheduled hours" description="Date overrides replace weekly hours on that date. Weekly hours can span midnight." id="scheduled-hours">
        <ul class="record-list">
            @forelse ($windows as $window)
                <li>
                    <strong>{{ $window->local_date ?? $weekdays[$window->iso_weekday] }}</strong>
                    @if ($window->isClosure())
                        <span>Closed all day</span>
                    @else
                        <span>{{ $formatTime($window->starts_at_minute) }}–{{ $formatTime($window->ends_at_minute) }}{{ $window->isOvernight() ? ' next day' : '' }}</span>
                    @endif
                    <form method="post" action="{{ route('availability.destroy', [...$parameters, $window->id]) }}">
                        @csrf @method('DELETE')
                        <button type="submit">Remove window</button>
                    </form>
                </li>
            @empty
                <li>Available every day when the {{ $type }} is enabled.</li>
            @endforelse
        </ul>
    </x-workspace.section>

    <x-workspace.section title="Add weekly hours" id="weekly-hours">
        <form method="post" action="{{ route('availability.store', $parameters) }}" class="editor-actions">
            @csrf
            <input type="hidden" name="kind" value="weekly">
            <label>Day of week
                <select name="iso_weekday" required>
                    @foreach ($weekdays as $day => $label)
                        <option value="{{ $day }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Start <input type="time" name="starts_at" required></label>
            <label>End (HH:MM) <input type="text" name="ends_at" placeholder="24:00" maxlength="5" required></label>
            <button type="submit">Add weekly hours</button>
        </form>
    </x-workspace.section>

    <x-workspace.section title="Add date override" description="Use special opening hours or record a full-day closure." id="date-override">
        <details>
            <summary>Special opening hours</summary>
            <form method="post" action="{{ route('availability.store', $parameters) }}" class="editor-actions">
                @csrf
                <input type="hidden" name="kind" value="opening">
                <label>Date <input type="date" name="local_date" required></label>
                <label>Start <input type="time" name="starts_at" required></label>
                <label>End (HH:MM) <input type="text" name="ends_at" placeholder="24:00" maxlength="5" required></label>
                <button type="submit">Add opening hours</button>
            </form>
        </details>
        <details>
            <summary>Full-day closure</summary>
            <form method="post" action="{{ route('availability.store', $parameters) }}" class="editor-actions">
                @csrf
                <input type="hidden" name="kind" value="closure">
                <label>Date <input type="date" name="local_date" required></label>
                <button type="submit">Add closure</button>
            </form>
        </details>
    </x-workspace.section>
</main>
</body>
</html>
