@extends('layouts.admin')

@section('page_title', 'Custom domains')
@section('page_eyebrow', 'Restaurant settings')
@section('page_description', $restaurant->name)

@section('content_body')
@if (is_array(session('dns_record')))
    <x-admin.card title="Add this DNS TXT record" id="dns-record">
        <p>The value appears only after the domain is added. Keep this page open until you have copied it.</p>
        <dl class="row mb-0">
            <dt class="col-sm-3">Name / host</dt><dd class="col-sm-9"><code>{{ session('dns_record')['name'] }}</code></dd>
            <dt class="col-sm-3">Value</dt><dd class="col-sm-9"><code>{{ session('dns_record')['value'] }}</code></dd>
        </dl>
    </x-admin.card>
@endif

<x-admin.card title="Connect a hostname" description="Enter a hostname such as menu.example.com. Do not include a scheme or path." id="domain-add">
    <form method="post" action="{{ route('restaurant-domains.store', $restaurant->slug) }}" class="tableleaf-form-grid">
        @csrf
        <label class="form-label tableleaf-form-wide">Hostname
            <input class="form-control" name="domain" type="text" value="{{ old('domain') }}" maxlength="253" required autocomplete="off" placeholder="menu.example.com">
        </label>
        <div class="tableleaf-form-wide"><button class="btn btn-primary" type="submit">Add domain</button></div>
    </form>
    <p class="form-text mb-0 mt-3">Plan {{ $plan['name'] }} uses {{ $usage['custom_domains'] }} of {{ $plan['max_custom_domains'] === null ? 'unlimited' : $plan['max_custom_domains'] }} custom domains.</p>
</x-admin.card>

<x-admin.card title="Connected hostnames" id="connected-hostnames">
    @forelse ($domains as $domain)
        <article class="border rounded-3 p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                <h3 class="h5 mb-0">{{ $domain->domain }}</h3>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge {{ $domain->verified_at ? 'text-bg-success' : 'text-bg-warning' }}">{{ $domain->verified_at ? 'DNS verified' : 'DNS pending' }}</span>
                    <span class="badge {{ $domain->tls_verified_at ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $domain->tls_verified_at ? 'HTTPS ready' : 'HTTPS pending' }}</span>
                </div>
            </div>
            <dl class="row mt-3 mb-3">
                <dt class="col-sm-3">DNS ownership</dt><dd class="col-sm-9">{{ $domain->verified_at ? 'Verified' : 'Pending TXT verification' }}</dd>
                <dt class="col-sm-3">TLS certificate</dt><dd class="col-sm-9">{{ $domain->tls_verified_at ? 'HTTPS preflight passed' : 'Pending Hostinger certificate and HTTPS preflight' }}</dd>
            </dl>
            <div class="tableleaf-actions">
                @unless ($domain->verified_at)
                    <form method="post" action="{{ route('restaurant-domains.verify-dns', [$restaurant->slug, $domain->id]) }}">
                        @csrf
                        <button class="btn btn-outline-primary" type="submit">Check DNS TXT record</button>
                    </form>
                    <p class="w-100 mb-0 small text-body-secondary">In Hostinger hPanel, add TXT name <code>_tableleaf-verify</code> in this domain’s DNS zone with the one-time value shown after you added it. DNS propagation can take time.</p>
                @elseif (! $domain->tls_verified_at)
                    <p class="w-100 mb-0 small text-body-secondary">In hPanel, attach this hostname to the site and install a valid certificate with SSL. Then run the HTTPS preflight. No custom-domain pages are served until it succeeds.</p>
                    <form method="post" action="{{ route('restaurant-domains.verify-tls', [$restaurant->slug, $domain->id]) }}">
                        @csrf
                        <button class="btn btn-outline-primary" type="submit">Check HTTPS and enable</button>
                    </form>
                @else
                    <p class="w-100 mb-0 small text-body-secondary">This domain serves the restaurant’s public website over HTTPS.</p>
                @endunless
                <form method="post" action="{{ route('restaurant-domains.destroy', [$restaurant->slug, $domain->id]) }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger" type="submit">Remove domain</button>
                </form>
            </div>
        </article>
    @empty
        <div class="tableleaf-empty-state"><p>No custom hostnames have been added.</p></div>
    @endforelse
</x-admin.card>
@endsection
