<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Custom domains · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor">
<main class="editor-container">
    <nav class="editor-actions" aria-label="Restaurant settings">
        <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Restaurant workspace</a>
        <a href="{{ route('website.index', $restaurant->slug) }}">Website settings</a>
    </nav>
    <h1>Custom domains</h1>
    <p>{{ $restaurant->name }}</p>

    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @if (is_array(session('dns_record')))
        <section class="editor-card" aria-labelledby="dns-record-heading">
            <h2 id="dns-record-heading">Add this DNS TXT record</h2>
            <p>The value appears only after the domain is added. Keep this page open until you have copied it.</p>
            <dl>
                <div><dt>Name / host</dt><dd><code>{{ session('dns_record')['name'] }}</code></dd></div>
                <div><dt>Value</dt><dd><code>{{ session('dns_record')['value'] }}</code></dd></div>
            </dl>
        </section>
    @endif

    <section class="editor-card" aria-labelledby="domain-add-heading">
        <h2 id="domain-add-heading">Connect a hostname</h2>
        <p>Enter a hostname such as <code>menu.example.com</code>. Do not include a scheme or path.</p>
        <form method="post" action="{{ route('restaurant-domains.store', $restaurant->slug) }}" class="editor-grid">
            @csrf
            <label class="editor-wide">Hostname<input name="domain" type="text" value="{{ old('domain') }}" maxlength="253" required autocomplete="off" placeholder="menu.example.com"></label>
            <div class="editor-actions editor-wide"><button type="submit">Add domain</button></div>
        </form>
        <p>Plan {{ $plan->name }} uses {{ $usage['custom_domains'] }} of {{ $plan->max_custom_domains === null ? 'unlimited' : $plan->max_custom_domains }} custom domains.</p>
    </section>

    <section aria-label="Connected hostnames">
        @forelse ($domains as $domain)
            <article class="editor-card">
                <h2>{{ $domain->domain }}</h2>
                <dl>
                    <div><dt>DNS ownership</dt><dd>{{ $domain->verified_at ? 'Verified' : 'Pending TXT verification' }}</dd></div>
                    <div><dt>TLS certificate</dt><dd>{{ $domain->tls_verified_at ? 'HTTPS preflight passed' : 'Pending Hostinger certificate and HTTPS preflight' }}</dd></div>
                </dl>
                @unless ($domain->verified_at)
                    <form method="post" action="{{ route('restaurant-domains.verify-dns', [$restaurant->slug, $domain->id]) }}">
                        @csrf
                        <button type="submit">Check DNS TXT record</button>
                    </form>
                    <p>In Hostinger hPanel, add TXT name <code>_tableleaf-verify</code> in this domain’s DNS zone with the one-time value shown after you added it. DNS propagation can take time.</p>
                @elseif (! $domain->tls_verified_at)
                    <p>In hPanel, attach this hostname to the site and install a valid certificate with SSL. Then run the HTTPS preflight. No custom-domain pages are served until it succeeds.</p>
                    <form method="post" action="{{ route('restaurant-domains.verify-tls', [$restaurant->slug, $domain->id]) }}">
                        @csrf
                        <button type="submit">Check HTTPS and enable</button>
                    </form>
                @else
                    <p>This domain serves the restaurant’s public website over HTTPS.</p>
                @endunless
                <form method="post" action="{{ route('restaurant-domains.destroy', [$restaurant->slug, $domain->id]) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit">Remove domain</button>
                </form>
            </article>
        @empty
            <p>No custom hostnames have been added.</p>
        @endforelse
    </section>
</main>
</body>
</html>
