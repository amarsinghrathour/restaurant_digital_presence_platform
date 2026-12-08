@extends('layouts.admin')

@section('page_title', 'Dining tables')
@section('page_eyebrow', 'Table service')
@section('page_description', 'Create and organize the tables guests can select when ordering.')

@section('content_body')
    <x-admin.card title="Add a table" description="Use the same name shown on a printed table QR code. Names must be unique in this restaurant.">
        <form method="post" action="{{ route('restaurant-tables.store', $restaurant->slug) }}" class="tableleaf-form-grid">
            @csrf
            <div>
                <label class="form-label" for="table-name">Table name</label>
                <input class="form-control" id="table-name" name="name" maxlength="80" value="{{ old('name') }}" placeholder="Table 1 or Patio 4" required>
            </div>
            <div>
                <label class="form-label" for="table-position">Display order</label>
                <input class="form-control" id="table-position" name="position" type="number" min="0" max="65535" value="{{ old('position', $tables->count()) }}">
            </div>
            <div class="tableleaf-form-wide tableleaf-form-actions">
                <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add table</button>
            </div>
        </form>
    </x-admin.card>

    <x-admin.card title="Restaurant tables" :description="$tables->total().' table records. Deactivated tables stay in the list so existing QR references remain safe.'">
        @if ($tables->isEmpty())
            <div class="tableleaf-empty-state"><p>No tables yet. Add the first table above to prepare your QR service.</p></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <caption class="visually-hidden">Manage restaurant dining tables</caption>
                    <thead>
                        <tr>
                            <th scope="col">Table</th>
                            <th scope="col" class="text-nowrap">Display order</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tables as $table)
                            <tr>
                                <td>
                                    <form id="table-update-{{ $table->id }}" method="post" action="{{ route('restaurant-tables.update', [$restaurant->slug, $table->id]) }}">
                                        @csrf
                                        @method('PATCH')
                                    </form>
                                    <label class="visually-hidden" for="table-name-{{ $table->id }}">Table name</label>
                                    <input class="form-control" id="table-name-{{ $table->id }}" name="name" form="table-update-{{ $table->id }}" maxlength="80" value="{{ old('name', $table->name) }}" required>
                                </td>
                                <td style="max-width: 10rem">
                                    <label class="visually-hidden" for="table-position-{{ $table->id }}">Display order</label>
                                    <input class="form-control" id="table-position-{{ $table->id }}" name="position" form="table-update-{{ $table->id }}" type="number" min="0" max="65535" value="{{ old('position', $table->position) }}" required>
                                </td>
                                <td><span class="badge {{ $table->active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $table->active ? 'Active' : 'Paused' }}</span></td>
                                <td>
                                    <div class="d-flex justify-content-end gap-2 flex-wrap">
                                        <button class="btn btn-sm btn-outline-primary" type="submit" form="table-update-{{ $table->id }}">Save</button>
                                        <form method="post" action="{{ route('restaurant-tables.active', [$restaurant->slug, $table->id]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="active" value="{{ $table->active ? '0' : '1' }}">
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $table->active ? 'Pause' : 'Activate' }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>

    @if ($tables->hasPages())
        <nav class="d-flex align-items-center justify-content-between gap-3 flex-wrap" aria-label="Table pages">
            @if ($tables->previousPageUrl())
                <a class="btn btn-outline-secondary" href="{{ $tables->previousPageUrl() }}">Previous page</a>
            @else
                <span></span>
            @endif
            <span class="text-body-secondary">Page {{ $tables->currentPage() }} of {{ $tables->lastPage() }}</span>
            @if ($tables->nextPageUrl())
                <a class="btn btn-outline-secondary" href="{{ $tables->nextPageUrl() }}">Next page</a>
            @endif
        </nav>
    @endif
@endsection
