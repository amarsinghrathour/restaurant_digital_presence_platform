@extends('layouts.admin')

@section('page_title', 'Ordering features')
@section('page_eyebrow', 'Restaurant settings')
@section('page_description', $restaurant->name)

@section('content_body')
    @unless ($planActive)
        <div class="alert alert-warning" role="status">Your assigned plan has expired. Premium table and ordering services are paused until the Tableleaf team renews or assigns a plan.</div>
    @endunless

    <x-admin.card title="Your plan's service features" :description="'Assigned plan: '.$planSnapshot['name'].'. Choose which included services your restaurant wants to use.'">
        <div class="list-group list-group-flush">
            @foreach ($featureDefinitions as $featureKey => $featureLabel)
                <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-3 px-0">
                    <div>
                        <h2 class="h6 mb-1">{{ $featureLabel }}</h2>
                        @if ($grantedFeatures[$featureKey])
                            <p class="form-text mb-0">Included with your assigned plan. You can turn this service on or off.</p>
                        @else
                            <p class="form-text mb-0">Not included with your assigned plan. Contact the Tableleaf team to change your plan.</p>
                        @endif
                    </div>
                        @if ($grantedFeatures[$featureKey] && $planActive)
                        <span class="badge {{ $preferences[$featureKey] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $preferences[$featureKey] ? 'Enabled' : 'Off' }}</span>
                        @elseif ($grantedFeatures[$featureKey])
                            <span class="badge text-bg-warning">Plan expired</span>
                    @else
                        <span class="badge text-bg-light border">Not included</span>
                    @endif
                </div>
            @endforeach
        </div>
    </x-admin.card>

    @if (collect($grantedFeatures)->contains(true) && $planActive)
        <x-admin.card title="Choose services" description="Guest ordering requires table management. Kitchen, customer tracking, and receipt options require guest ordering.">
            <form method="post" action="{{ route('workspace.features.update', $restaurant->slug) }}">
                @csrf
                @method('PUT')
                <div class="tableleaf-form-grid">
                    @foreach ($featureDefinitions as $featureKey => $featureLabel)
                        @if ($grantedFeatures[$featureKey])
                            <div class="tableleaf-form-wide">
                                <input type="hidden" name="features[{{ $featureKey }}]" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" id="restaurant-feature-{{ $featureKey }}" name="features[{{ $featureKey }}]" value="1" type="checkbox" @checked((bool) old('features.'.$featureKey, $preferences[$featureKey]))>
                                    <label class="form-check-label" for="restaurant-feature-{{ $featureKey }}">{{ $featureLabel }}</label>
                                </div>
                                @error('features.'.$featureKey)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        @endif
                    @endforeach
                </div>

                @if ($upiSettingsAvailable)
                    <div class="border-top mt-4 pt-4">
                        <h2 class="h5">UPI checkout</h2>
                        <p class="form-text">Add your UPI ID to offer an order-specific payment QR after a guest requests the bill. New orders go straight to the kitchen; staff confirm UPI payments after checking them.</p>
                        @if ($restaurant->currency !== 'INR')
                            <div class="alert alert-warning" role="status">UPI checkout requires your restaurant currency to be INR. Clear any saved UPI ID before changing payment currency.</div>
                        @endif
                        <div class="tableleaf-form-grid">
                            <div>
                                <label class="form-label" for="upi-vpa">Restaurant UPI ID</label>
                                <input class="form-control" id="upi-vpa" name="upi_vpa" type="text" value="{{ old('upi_vpa', $restaurant->upi_vpa) }}" maxlength="255" placeholder="restaurant@bank" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="upi-vpa-help">
                                <div id="upi-vpa-help" class="form-text">Leave blank to disable online UPI. Guests can still order and pay your staff at the restaurant. Example: restaurant@okaxis.</div>
                                @error('upi_vpa')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div>
                                <label class="form-label" for="upi-validity">Payment QR validity (minutes)</label>
                                <input class="form-control" id="upi-validity" name="upi_payment_validity_minutes" type="number" min="1" max="120" step="1" required value="{{ old('upi_payment_validity_minutes', $restaurant->upi_payment_validity_minutes ?? 15) }}" aria-describedby="upi-validity-help">
                                <div id="upi-validity-help" class="form-text">Choose from 1 to 120 minutes. After this time, the payment page hides the QR. Saved copies may still be scannable; staff can confirm late payments after checking UPI activity.</div>
                                @error('upi_payment_validity_minutes')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                @endif

                <div class="tableleaf-form-actions">
                    <button class="btn btn-primary" type="submit">Save service settings</button>
                </div>
            </form>
        </x-admin.card>
    @elseif (collect($grantedFeatures)->contains(true))
        <x-admin.card title="Premium services are paused" description="Your assigned plan includes these features, but the plan term has expired. The Tableleaf team must renew or assign a plan before these services can run.">
            <a class="btn btn-outline-primary" href="{{ route('restaurant-plans.index', $restaurant->slug) }}">View plan details</a>
        </x-admin.card>
    @else
        <x-admin.card title="Premium features are not enabled" description="Your current plan does not include table service or ordering. Menu browsing and existing QR codes continue to work as usual.">
            <a class="btn btn-outline-primary" href="{{ route('restaurant-plans.index', $restaurant->slug) }}">View plan options</a>
        </x-admin.card>
    @endif
@endsection
