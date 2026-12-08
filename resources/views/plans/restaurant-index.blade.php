@extends('layouts.admin')

@section('page_title', 'Plan and upgrades')
@section('page_eyebrow', $restaurant->name)
@section('page_description', 'Review your current plan and request a change. Payments and renewals are handled outside Tableleaf.')

@section('content_body')
    <x-admin.card title="Your current plan" description="Your plan limits are saved as an assignment snapshot and remain fixed for this term.">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h2 class="h3 mb-1">{{ $currentPlan['name'] }}</h2>
                @if (filled($currentPlan['description']))<p class="text-body-secondary mb-0">{{ $currentPlan['description'] }}</p>@endif
            </div>
            <span class="badge {{ $planIsActive ? 'text-bg-success' : 'text-bg-danger' }}">{{ $planIsActive ? 'Active' : 'Expired' }}</span>
        </div>
        <dl class="platform-capacity-grid mt-3 mb-0">
            <div><dt>Menus</dt><dd>{{ $currentPlan['max_menus'] ?? 'Unlimited' }}</dd></div>
            <div><dt>Dishes</dt><dd>{{ $currentPlan['max_dishes'] ?? 'Unlimited' }}</dd></div>
            <div><dt>Staff</dt><dd>{{ $currentPlan['max_staff'] ?? 'Unlimited' }}</dd></div>
            <div><dt>QR codes</dt><dd>{{ $currentPlan['max_qr_codes'] ?? 'Unlimited' }}</dd></div>
            <div><dt>Custom domains</dt><dd>{{ $currentPlan['max_custom_domains'] ?? 'Unlimited' }}</dd></div>
            <div><dt>Term ends</dt><dd>{{ $restaurant->plan_expires_at?->format('M j, Y') ?? 'No expiry recorded' }}</dd></div>
        </dl>
    </x-admin.card>

    @if ($pendingChange)
        <x-admin.card title="Plan request in progress" description="Only one plan request can be active at a time.">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div>
                    <p class="mb-1"><strong>{{ ucfirst($pendingChange->change_type) }} request:</strong> {{ $pendingChange->targetPlan?->name ?? 'Plan unavailable' }}</p>
                    <p class="text-body-secondary mb-0">
                        @if ($pendingChange->status === 'scheduled')
                            Approved and scheduled for {{ $pendingChange->effective_at?->format('M j, Y g:i a') }}. Your current plan remains available until then.
                        @else
                            Waiting for the Tableleaf team to review your request.
                        @endif
                    </p>
                </div>
                <span class="badge {{ $pendingChange->status === 'scheduled' ? 'text-bg-primary' : 'text-bg-warning' }}">{{ ucfirst($pendingChange->status) }}</span>
            </div>
        </x-admin.card>
    @endif

    @if ($latestChange?->status === 'rejected')
        <x-admin.card title="Previous request decision" description="Your latest plan request was reviewed by the Tableleaf team.">
            <p class="mb-1"><strong>{{ ucfirst($latestChange->change_type) }} request for {{ $latestChange->targetPlan?->name ?? 'a plan' }} was rejected.</strong></p>
            <p class="text-body-secondary mb-0">{{ $latestChange->rejection_reason }}</p>
        </x-admin.card>
    @endif

    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <x-admin.card title="Upgrade your plan" description="Choose a higher-capacity offer. The change takes effect only after superadmin approval.">
                @if (! $planIsActive)
                    <div class="alert alert-warning mb-0">Your current plan has expired. Contact the Tableleaf team to renew or assign an active plan before requesting an upgrade.</div>
                @elseif ($pendingChange)
                    <div class="tableleaf-empty-state"><p class="mb-0">Resolve the current request before submitting another plan change.</p></div>
                @elseif ($upgradePlans->isEmpty())
                    <div class="tableleaf-empty-state"><p class="mb-0">There are no higher-capacity plans available right now.</p></div>
                @else
                    <div class="d-grid gap-3">
                        @foreach ($upgradePlans as $plan)
                            <article class="platform-plan-card">
                                <div class="d-flex justify-content-between gap-3"><h3>{{ $plan->name }}</h3><span class="badge text-bg-light">{{ $plan->duration_days }} days</span></div>
                                @if (filled($plan->description))<p class="platform-plan-description">{{ $plan->description }}</p>@endif
                                <dl class="platform-capacity-grid">
                                    <div><dt>Menus</dt><dd>{{ $plan->max_menus ?? 'Unlimited' }}</dd></div>
                                    <div><dt>Dishes</dt><dd>{{ $plan->max_dishes ?? 'Unlimited' }}</dd></div>
                                    <div><dt>Staff</dt><dd>{{ $plan->max_staff ?? 'Unlimited' }}</dd></div>
                                    <div><dt>QR codes</dt><dd>{{ $plan->max_qr_codes ?? 'Unlimited' }}</dd></div>
                                    <div><dt>Custom domains</dt><dd>{{ $plan->max_custom_domains ?? 'Unlimited' }}</dd></div>
                                </dl>
                                <form method="post" action="{{ route('restaurant-plans.request', $restaurant->slug) }}" class="mt-auto">
                                    @csrf
                                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                    <input type="hidden" name="change_type" value="upgrade">
                                    <button class="btn btn-primary" type="submit">Request upgrade</button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                @endif
            </x-admin.card>
        </div>
        <div class="col-12 col-xl-6">
            <x-admin.card title="Request a downgrade" description="An approved downgrade starts automatically when your current term expires.">
                @if ($restaurant->plan_expires_at === null)
                    <div class="alert alert-info mb-0">Your account has no recorded plan expiry yet. Ask the Tableleaf team to record the externally managed term before scheduling a downgrade.</div>
                @elseif (! $planIsActive)
                    <div class="alert alert-warning mb-0">Your current plan has expired. Contact the Tableleaf team to renew or assign an active plan.</div>
                @elseif ($pendingChange)
                    <div class="tableleaf-empty-state"><p class="mb-0">Resolve the current request before submitting another plan change.</p></div>
                @elseif ($downgradePlans->isEmpty())
                    <div class="tableleaf-empty-state"><p class="mb-0">There are no lower-capacity plans available right now.</p></div>
                @else
                    <p class="small text-body-secondary">Current term ends {{ $restaurant->plan_expires_at->format('M j, Y') }}. The selected plan will begin after that date if approved.</p>
                    <div class="d-grid gap-3">
                        @foreach ($downgradePlans as $plan)
                            <article class="platform-plan-card">
                                <div class="d-flex justify-content-between gap-3"><h3>{{ $plan->name }}</h3><span class="badge text-bg-light">{{ $plan->duration_days }} days</span></div>
                                @if (filled($plan->description))<p class="platform-plan-description">{{ $plan->description }}</p>@endif
                                <dl class="platform-capacity-grid">
                                    <div><dt>Menus</dt><dd>{{ $plan->max_menus ?? 'Unlimited' }}</dd></div>
                                    <div><dt>Dishes</dt><dd>{{ $plan->max_dishes ?? 'Unlimited' }}</dd></div>
                                    <div><dt>Staff</dt><dd>{{ $plan->max_staff ?? 'Unlimited' }}</dd></div>
                                    <div><dt>QR codes</dt><dd>{{ $plan->max_qr_codes ?? 'Unlimited' }}</dd></div>
                                    <div><dt>Custom domains</dt><dd>{{ $plan->max_custom_domains ?? 'Unlimited' }}</dd></div>
                                </dl>
                                <form method="post" action="{{ route('restaurant-plans.request', $restaurant->slug) }}" class="mt-auto">
                                    @csrf
                                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                    <input type="hidden" name="change_type" value="downgrade">
                                    <button class="btn btn-outline-primary" type="submit">Request downgrade</button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                @endif
            </x-admin.card>
        </div>
    </div>
@stop
