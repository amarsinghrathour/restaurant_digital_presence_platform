@extends('layouts.admin')

@section('page_title', 'QR analytics')
@section('page_eyebrow', 'Guests and QR')
@section('page_description', $restaurant->name)

@section('content_body')
    <x-admin.card title="Report filters" class="qr-analytics-card">
        <form method="get" action="{{ route('qr-analytics.index', $restaurant->slug) }}" class="tableleaf-form-grid">
            <div>
                <label class="form-label" for="days">Time range</label>
                <select class="form-select" id="days" name="days">
                    @foreach ([7, 30, 90] as $option)
                        <option value="{{ $option }}" @selected($days === $option)>Last {{ $option }} days</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="grouping">Group by</label>
                <select class="form-select" id="grouping" name="grouping">
                    <option value="day" @selected($grouping === 'day')>Day</option>
                    <option value="month" @selected($grouping === 'month')>Month</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="code">QR code</label>
                <select class="form-select" id="code" name="code">
                    <option value="">All codes</option>
                    <option value="legacy" @selected($code === 'legacy')>Original menu QR</option>
                    @foreach ($codes as $option)
                        <option value="{{ $option->id }}" @selected($code === (string) $option->id)>{{ $option->name }}{{ $option->table_label ? ' · '.$option->table_label : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="destination">Destination</label>
                <select class="form-select" id="destination" name="destination">
                    <option value="">All destinations</option>
                    @foreach ($destinationOptions as $option)
                        <option value="{{ $option->value }}" @selected($destination === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="tableleaf-form-wide tableleaf-form-actions">
                <button class="btn btn-primary" type="submit">Apply filters</button>
                <a class="btn btn-outline-secondary" href="{{ route('qr-analytics.index', $restaurant->slug) }}">Clear filters</a>
            </div>
        </form>
    </x-admin.card>

    <x-admin.card title="Scan activity" :description="$start.' to '.$end.' in the restaurant’s time zone.'" class="qr-analytics-card">
        @if ($periods->isEmpty())
            <div class="tableleaf-empty-state"><p>No successful QR redirects match these filters.</p></div>
        @else
            <dl class="analytics-totals">
                <div><dt>Successful redirects</dt><dd>{{ number_format($periods->sum('total_scans')) }}</dd></div>
                <div><dt>Daily unique visits, summed</dt><dd>{{ number_format($periods->sum('daily_visitors')) }}</dd></div>
            </dl>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th scope="col">{{ $grouping === 'month' ? 'Month' : 'Date' }}</th>
                            <th scope="col">Successful redirects</th>
                            <th scope="col">{{ $grouping === 'month' ? 'Daily unique visits, summed' : 'Estimated unique visits' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($periods as $period)
                            <tr>
                                <th scope="row">{{ $period->period }}</th>
                                <td>{{ number_format((int) $period->total_scans) }}</td>
                                <td>{{ number_format((int) $period->daily_visitors) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="analytics-note">Unique visits are estimated per browser session and day. Monthly totals add those daily estimates. The same browser can count on more than one day.</p>
    </x-admin.card>

    <div class="analytics-breakdown">
        <x-admin.card title="Destinations" class="qr-analytics-card">
            <dl class="analytics-breakdown-list">
                @forelse ($destinations as $row)
                    <div>
                        <dt>{{ \App\Domain\Restaurants\RestaurantQrDestination::tryFrom($row->destination ?? '')?->label() ?? 'Original menu QR' }}</dt>
                        <dd>{{ number_format((int) $row->total_scans) }}</dd>
                    </div>
                @empty
                    <div><dt>No destinations recorded.</dt></div>
                @endforelse
            </dl>
        </x-admin.card>
        <x-admin.card title="Devices" class="qr-analytics-card">
            <dl class="analytics-breakdown-list">
                @forelse ($devices as $row)
                    <div><dt>{{ ucfirst($row->device) }}</dt><dd>{{ number_format((int) $row->total_scans) }}</dd></div>
                @empty
                    <div><dt>No devices recorded.</dt></div>
                @endforelse
            </dl>
        </x-admin.card>
        <x-admin.card title="Top referrer domains" class="qr-analytics-card">
            <dl class="analytics-breakdown-list">
                @forelse ($referrers as $row)
                    <div><dt>{{ $row->referrer_host }}</dt><dd>{{ number_format((int) $row->total_scans) }}</dd></div>
                @empty
                    <div><dt>No referrer domains recorded.</dt></div>
                @endforelse
            </dl>
        </x-admin.card>
    </div>
    <p class="analytics-note">Scan records are retained for {{ $retentionDays }} days. Referrer reporting retains the hostname only.</p>
@endsection

@push('admin_css')
    <link rel="stylesheet" href="{{ asset('css/qr-analytics.css') }}">
    <style>
        .qr-analytics-card p:last-child { margin-bottom: 0; }
        .analytics-totals { display: flex; flex-wrap: wrap; gap: .75rem 2rem; margin: 0 0 1rem; }
        .analytics-totals dd { margin: .15rem 0 0; font-size: 1.65rem; font-weight: 650; }
        .analytics-breakdown { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1rem; }
        .analytics-breakdown .tableleaf-card { min-width: 0; margin: 0; }
        .analytics-breakdown-list { margin: 0; }
        .analytics-breakdown-list div { display: flex; justify-content: space-between; gap: .7rem; padding: .3rem 0; }
        .analytics-breakdown-list dt { overflow-wrap: anywhere; }
        .analytics-breakdown-list dd { margin: 0; font-variant-numeric: tabular-nums; }
        .analytics-note { margin: 0 0 1rem; color: var(--bs-secondary-color); font-size: .9rem; }
    </style>
@endpush
