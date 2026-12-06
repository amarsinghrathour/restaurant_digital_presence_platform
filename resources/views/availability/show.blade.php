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
<main class="menu-body">
    @include('filament.workspace-back-link')
    <h1>{{ $target->name }} availability</h1>
    <p>{{ ucfirst($type) }} · {{ $restaurant->timezone }}</p>
    @include('availability.feedback')

    <section aria-labelledby="windows-heading">
        <h2 id="windows-heading">Scheduled hours</h2>
        <p>Date overrides replace weekly hours on the selected date. Weekly hours can span midnight.</p>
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
    </section>

    <section aria-labelledby="weekly-heading">
        <h2 id="weekly-heading">Add weekly hours</h2>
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
    </section>

    <section aria-labelledby="date-heading">
        <h2 id="date-heading">Add date override</h2>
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
    </section>
</main>
</body>
</html>
