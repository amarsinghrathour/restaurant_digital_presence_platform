@extends('layouts.admin')

@section('page_title', 'WhatsApp automation')
@section('page_eyebrow', 'Guest communication')
@section('page_description', $restaurant->name)

@section('content_body')
    @if ($statusMessage)
        <div class="alert alert-success tableleaf-feedback" role="status">{{ $statusMessage }}</div>
    @endif

    @if ($errorMessage)
        <div class="alert alert-danger tableleaf-feedback" role="alert">{{ $errorMessage }}</div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <x-admin.card title="Restaurant WhatsApp account" description="Connect the WhatsApp Business account that your restaurant owns. Tableleaf will use it for consented order updates and guest service.">
                @if ($connection)
                    @php
                        $connectionStatus = $connection->status ?? 'connected';
                        $statusLabel = match ($connectionStatus) {
                            'connected', 'active', 'ready' => 'Connected',
                            'pending', 'connecting' => 'Setup in progress',
                            'error', 'disconnected', 'revoked' => 'Needs attention',
                            default => str($connectionStatus)->replace('_', ' ')->title(),
                        };
                        $statusClass = in_array($connectionStatus, ['connected', 'active', 'ready'], true)
                            ? 'text-bg-success'
                            : (in_array($connectionStatus, ['pending', 'connecting'], true) ? 'text-bg-warning' : 'text-bg-secondary');
                    @endphp

                    <dl class="row mb-4">
                        <dt class="col-sm-4">Connection</dt>
                        <dd class="col-sm-8"><span class="badge {{ $statusClass }}">{{ $statusLabel }}</span></dd>
                        <dt class="col-sm-4">Business</dt>
                        <dd class="col-sm-8">{{ $connection->business_name ?: 'Business name unavailable' }}</dd>
                        <dt class="col-sm-4">WhatsApp number</dt>
                        <dd class="col-sm-8">{{ $connection->display_phone_number ?: 'Number unavailable' }}</dd>
                        @if ($connection->connected_at)
                            <dt class="col-sm-4">Connected</dt>
                            <dd class="col-sm-8">{{ $connection->connected_at->format('M j, Y g:i a') }}</dd>
                        @endif
                    </dl>

                    @if ($canConnect)
                        <form method="post" action="{{ route('whatsapp.settings.disconnect', $restaurant->slug) }}" onsubmit="return confirm('Disconnect this WhatsApp Business account? New Tableleaf messages will stop.');">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-outline-danger" type="submit"><i class="bi bi-plug me-1" aria-hidden="true"></i>Disconnect account</button>
                        </form>
                    @endif
                @else
                    <div class="tableleaf-empty-state mb-4">
                        <div class="d-flex align-items-start gap-3">
                            <span class="fs-3 text-success" aria-hidden="true"><i class="bi bi-whatsapp"></i></span>
                            <div>
                                <h3 class="h5">No account connected</h3>
                                <p class="mb-0">Connect through Meta’s secure business onboarding. You’ll choose or create the WhatsApp Business account and number for {{ $restaurant->name }}.</p>
                            </div>
                        </div>
                    </div>

                    @if ($canConnect && $embeddedSignupEnabled && ! session()->has('whatsapp_signup_state_token'))
                        <form method="post" action="{{ route('whatsapp.settings.start', $restaurant->slug) }}">
                            @csrf
                            <button class="btn btn-primary" type="submit"><i class="bi bi-whatsapp me-1" aria-hidden="true"></i>Connect with Meta</button>
                        </form>
                    @elseif (session()->has('whatsapp_signup_state_token'))
                        <div class="alert alert-info" role="status">Opening Meta’s secure business onboarding…</div>
                        <form id="whatsapp-signup-complete" method="post" action="{{ route('whatsapp.settings.complete', $restaurant->slug) }}" class="d-none">
                            @csrf
                            <input type="hidden" name="state" value="{{ session('whatsapp_signup_state_token') }}">
                            <input type="hidden" name="code" id="whatsapp-auth-code">
                            <input type="hidden" name="business_account_id" id="whatsapp-business-account-id">
                            <input type="hidden" name="phone_number_id" id="whatsapp-phone-number-id">
                        </form>
                        <script>
                            window.fbAsyncInit = function () {
                                FB.init({ appId: @json(config('services.whatsapp.app_id')), cookie: true, xfbml: false, version: @json(config('services.whatsapp.api_version')) });
                                FB.login(function (response) {
                                    if (response.authResponse && response.authResponse.code) {
                                        window.whatsappSignupCode = response.authResponse.code;
                                        window.finishWhatsAppSignupIfReady();
                                    } else {
                                        window.location.assign(@json(route('whatsapp.settings.index', $restaurant->slug)));
                                    }
                                }, { config_id: @json(config('services.whatsapp.config_id')), response_type: 'code', override_default_response_type: true, extras: { featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: 3 } });
                            };
                            window.whatsappSignupAssets = null;
                            window.finishWhatsAppSignupIfReady = function () {
                                if (!window.whatsappSignupCode || !window.whatsappSignupAssets) return;
                                document.getElementById('whatsapp-auth-code').value = window.whatsappSignupCode;
                                document.getElementById('whatsapp-business-account-id').value = window.whatsappSignupAssets.waba_id || '';
                                document.getElementById('whatsapp-phone-number-id').value = window.whatsappSignupAssets.phone_number_id || '';
                                if (window.whatsappSignupAssets.waba_id && window.whatsappSignupAssets.phone_number_id) {
                                    document.getElementById('whatsapp-signup-complete').submit();
                                }
                            };
                            window.addEventListener('message', function (event) {
                                if (event.origin !== 'https://www.facebook.com' && event.origin !== 'https://web.facebook.com') return;
                                let payload;
                                try { payload = typeof event.data === 'string' ? JSON.parse(event.data) : event.data; } catch (_) { return; }
                                if (payload?.type !== 'WA_EMBEDDED_SIGNUP' || payload?.event !== 'FINISH') return;
                                window.whatsappSignupAssets = payload.data || {};
                                window.finishWhatsAppSignupIfReady();
                            });
                            (function (d, s, id) { let js, fjs = d.getElementsByTagName(s)[0]; if (d.getElementById(id)) return; js = d.createElement(s); js.id = id; js.src = 'https://connect.facebook.net/en_US/sdk.js'; fjs.parentNode.insertBefore(js, fjs); }(document, 'script', 'facebook-jssdk'));
                        </script>
                    @elseif (! $embeddedSignupEnabled)
                        <div class="alert alert-info mb-0" role="status">Meta onboarding is not configured yet. Ask your Tableleaf administrator to finish the platform app setup.</div>
                    @else
                        <div class="alert alert-secondary mb-0" role="status">Only a restaurant owner or manager can connect this account.</div>
                    @endif
                @endif
            </x-admin.card>
        </div>

        <div class="col-12 col-xl-5">
            <x-admin.card title="How it works" description="WhatsApp supports the restaurant’s existing service flow.">
                <ol class="ps-3 mb-4">
                    <li class="mb-2">Guests choose whether to receive WhatsApp order updates when placing an order.</li>
                    <li class="mb-2">Tableleaf sends selected updates from the restaurant’s connected number.</li>
                    <li class="mb-2">Staff continue to manage preparation, service and payment in the restaurant workspace.</li>
                    <li>Guests can opt out by replying STOP. Other inbound chat automation is not included in this release.</li>
                </ol>
                <div class="alert alert-light border mb-0" role="note">
                    <strong>Payment safety:</strong> WhatsApp replies and uploaded screenshots never confirm payment. Staff must verify payment in the Tableleaf workspace.
                </div>
            </x-admin.card>

            <x-admin.card class="mt-4" title="Customer messages" description="Keep messages expected and useful.">
                <ul class="mb-0 ps-3">
                    <li class="mb-2">Order updates require the guest’s separate permission.</li>
                    <li class="mb-2">Guests can opt out of WhatsApp messages.</li>
                    <li>Promotional messages are not part of this service connection.</li>
                </ul>
            </x-admin.card>
        </div>
    </div>
@endsection
