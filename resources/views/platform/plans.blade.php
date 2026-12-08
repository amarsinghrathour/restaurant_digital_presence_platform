@extends('layouts.admin')

@section('page_title', 'Plans and limits')
@section('page_eyebrow', 'Platform administration')
@section('page_description', 'Configure restaurant capacities and current plan assignments. Billing and payment collection are disabled.')

@section('content_body')
    <x-admin.card title="Plan catalogue" description="Blank capacity fields mean unlimited. Editing a plan changes future assignments only; existing restaurants keep their assigned plan snapshot.">
        @if ($plans->isEmpty())
            <div class="tableleaf-empty-state"><p>No plans are configured.</p></div>
        @else
            <div class="row g-3">
                @foreach ($plans as $plan)
                    <div class="col-12 col-md-6 col-xxl-4">
                        <article class="platform-plan-card h-100">
                            <div class="d-flex align-items-start justify-content-between gap-3">
                                <div><h2>{{ $plan->name }}</h2><div class="small text-body-secondary">{{ $plan->slug }} · order {{ $plan->position }}</div></div>
                                <span class="badge {{ $plan->active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $plan->active ? 'Active' : 'Inactive' }}</span>
                            </div>
                            @if ($plan->description)<p class="platform-plan-description">{{ $plan->description }}</p>@endif
                            <dl class="platform-capacity-grid">
                                <div><dt>Menus</dt><dd>{{ $plan->max_menus ?? 'Unlimited' }}</dd></div>
                                <div><dt>Dishes</dt><dd>{{ $plan->max_dishes ?? 'Unlimited' }}</dd></div>
                                <div><dt>Staff</dt><dd>{{ $plan->max_staff ?? 'Unlimited' }}</dd></div>
                                <div><dt>QR codes</dt><dd>{{ $plan->max_qr_codes ?? 'Unlimited' }}</dd></div>
                                <div><dt>Custom domains</dt><dd>{{ $plan->max_custom_domains ?? 'Unlimited' }}</dd></div>
                            </dl>
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('platform.admin.plans', ['edit' => $plan->id]) }}#plan-form">Edit plan</a>
                        </article>
                    </div>
                @endforeach
            </div>
        @endif
    </x-admin.card>

    <x-admin.card id="plan-form" :title="$editingPlan ? 'Edit '.$editingPlan->name : 'Create a plan'" description="Plan limits are enforced when new records are created. Reassign a restaurant to apply later plan edits.">
        <form method="post" action="{{ route('platform.admin.plans.save') }}" class="tableleaf-form-grid">
            @csrf
            <input type="hidden" name="plan_id" value="{{ old('plan_id', $editingPlan?->id) }}">
            <div><label class="form-label" for="plan-name">Plan name</label><input class="form-control" id="plan-name" name="name" value="{{ old('name', $editingPlan?->name) }}" required maxlength="100"></div>
            <div><label class="form-label" for="plan-slug">Plan slug</label><input class="form-control" id="plan-slug" name="slug" value="{{ old('slug', $editingPlan?->slug) }}" maxlength="80" placeholder="Generated from name if blank"></div>
            <div class="tableleaf-form-wide"><label class="form-label" for="plan-description">Description</label><textarea class="form-control" id="plan-description" name="description" maxlength="1000" rows="2">{{ old('description', $editingPlan?->description) }}</textarea></div>
            <div><label class="form-label" for="plan-position">Display order</label><input class="form-control" id="plan-position" name="position" type="number" value="{{ old('position', $editingPlan?->position ?? 0) }}" required min="0" max="65535"></div>
            <div><label class="form-label" for="plan-menus">Menus</label><input class="form-control" id="plan-menus" name="max_menus" type="number" value="{{ old('max_menus', $editingPlan?->max_menus ?? ($editingPlan ? '' : 3)) }}" min="1"><div class="form-text">Blank means unlimited.</div></div>
            <div><label class="form-label" for="plan-dishes">Dishes</label><input class="form-control" id="plan-dishes" name="max_dishes" type="number" value="{{ old('max_dishes', $editingPlan?->max_dishes) }}" min="0"><div class="form-text">Blank means unlimited.</div></div>
            <div><label class="form-label" for="plan-staff">Staff accounts</label><input class="form-control" id="plan-staff" name="max_staff" type="number" value="{{ old('max_staff', $editingPlan?->max_staff) }}" min="0"><div class="form-text">Blank means unlimited.</div></div>
            <div><label class="form-label" for="plan-qr-codes">QR codes</label><input class="form-control" id="plan-qr-codes" name="max_qr_codes" type="number" value="{{ old('max_qr_codes', $editingPlan?->max_qr_codes) }}" min="0"><div class="form-text">Blank means unlimited.</div></div>
            <div><label class="form-label" for="plan-domains">Custom domains</label><input class="form-control" id="plan-domains" name="max_custom_domains" type="number" value="{{ old('max_custom_domains', $editingPlan?->max_custom_domains ?? ($editingPlan ? '' : 0)) }}" min="0"><div class="form-text">Blank means unlimited.</div></div>
            <div class="tableleaf-form-wide"><input type="hidden" name="active" value="0"><div class="form-check"><input class="form-check-input" id="plan-active" name="active" value="1" type="checkbox" @checked((bool) old('active', $editingPlan?->active ?? true))><label class="form-check-label" for="plan-active">Available for new assignments</label></div></div>
            <div class="tableleaf-form-wide tableleaf-form-actions"><button class="btn btn-primary" type="submit">{{ $editingPlan ? 'Save plan' : 'Create plan' }}</button>@if ($editingPlan)<a class="btn btn-outline-secondary" href="{{ route('platform.admin.plans') }}">Cancel</a>@endif</div>
        </form>
    </x-admin.card>

    <x-admin.card title="Assign a plan" description="Assignments save a snapshot of the plan name, description, and limits. Reassign to apply plan catalogue changes; existing restaurant records are preserved.">
        <form method="get" action="{{ route('platform.admin.plans') }}" class="d-flex flex-wrap align-items-end gap-3 mb-4">
            <div class="flex-grow-1" style="max-width: 34rem"><label class="form-label" for="restaurant-search">Find restaurants</label><input class="form-control" id="restaurant-search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Restaurant name or slug"></div>
            <button class="btn btn-outline-primary" type="submit">Search</button>
        </form>
        <form method="post" action="{{ route('platform.admin.plans.assign') }}" class="tableleaf-form-grid">
            @csrf
            <div><label class="form-label" for="assign-restaurant">Restaurant</label><select class="form-select" id="assign-restaurant" name="restaurant_id" required><option value="">Choose a restaurant</option>@foreach ($restaurants as $option)<option value="{{ $option->id }}" @selected((string) old('restaurant_id', $selectedRestaurant?->id) === (string) $option->id)>{{ $option->name }} · {{ $option->slug }}</option>@endforeach</select></div>
            <div><label class="form-label" for="assign-plan">Plan</label><select class="form-select" id="assign-plan" name="plan_id" required><option value="">Choose a plan</option>@foreach ($assignablePlans as $option)<option value="{{ $option->id }}" @selected((string) old('plan_id') === (string) $option->id)>{{ $option->name }}</option>@endforeach</select></div>
            <div class="tableleaf-form-wide tableleaf-form-actions"><button class="btn btn-primary" type="submit">Assign plan</button></div>
        </form>

        @if ($selectedRestaurant && $selectedUsage)
            <section class="platform-usage" aria-live="polite">
                <h3>{{ $selectedRestaurant->name }} current usage</h3>
                <p>Assigned plan: <strong>{{ $selectedPlanSnapshot['name'] ?? 'Unassigned' }}</strong></p>
                <dl class="platform-capacity-grid">
                    @foreach ($capacityKeys as $usageKey => $limitKey)
                        @php($limit = $selectedPlanSnapshot[$limitKey] ?? null)
                        <div><dt>{{ str_replace('_', ' ', ucfirst($usageKey)) }}</dt><dd>{{ $selectedUsage[$usageKey] }} / {{ $limit ?? 'Unlimited' }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif
    </x-admin.card>
@stop

@push('admin_css')
    <style>
        .platform-plan-card { display:flex; flex-direction:column; padding:1.15rem; border:1px solid var(--tableleaf-border); border-radius:var(--tableleaf-radius-sm); }
        .platform-plan-card h2 { margin:0 0 .2rem; font-size:1.1rem; font-weight:650; }
        .platform-plan-description { margin:.85rem 0 0; color:var(--tableleaf-muted); }
        .platform-capacity-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(8rem,1fr)); gap:.75rem 1rem; margin:1rem 0; }
        .platform-capacity-grid div { min-width:0; }
        .platform-capacity-grid dt { color:var(--tableleaf-muted); font-size:.75rem; font-weight:700; text-transform:uppercase; }
        .platform-capacity-grid dd { margin:.2rem 0 0; font-weight:650; overflow-wrap:anywhere; }
        .platform-plan-card .btn { align-self:flex-start; margin-top:auto; }
        .platform-usage { margin-top:1.5rem; padding:1rem; border:1px solid var(--tableleaf-border); border-radius:var(--tableleaf-radius-sm); background:var(--bs-secondary-bg); }
        .platform-usage h3 { font-size:1rem; font-weight:650; }
    </style>
@endpush
