# Custom restaurant domains

Custom domains are tenant-owned aliases for a published restaurant's guest site. The feature is intended for Hostinger shared hosting, where the application can verify ownership and HTTPS readiness but cannot provision certificates itself.

## Ownership and readiness

`restaurant_domains` stores a normalized, globally unique hostname, its restaurant, an HMAC digest of the TXT challenge, and separate `verified_at` and `tls_verified_at` timestamps. The domain manager is available to restaurant owners and managers who can edit appearance. Creating a domain checks the `custom_domains` plan entitlement inside a transaction after locking the restaurant row. Removing a domain is tenant scoped and audited.

The displayed TXT value is generated once and shown in the creation response. The database stores only its HMAC digest. The restaurant administrator adds `_tableleaf-verify.<hostname>` as a TXT record in the DNS provider. “Verify DNS” queries that record and compares the candidate through the HMAC. DNS verification proves ownership only; it does not enable public traffic.

After DNS verification and Hostinger addon-domain mapping, the administrator must use hPanel to enable/issue SSL for the domain and configure HTTPS to reach this Laravel application. Once HTTPS is live, “Verify TLS” makes a certificate-validated request to the exact HTTPS host and a one-time proof path. The cURL request pins the connection to one resolved globally routable IPv4 address, disables proxies, does not follow redirects, and accepts at most the 64-byte proof. The Laravel endpoint signs a fresh nonce with the app key; a static response from another HTTPS service cannot pass. `tls_verified_at` is set only when the signed proof matches. This is a preflight check, not certificate provisioning or renewal. The preflight checks one resolved public IPv4 address. If Hostinger renews or changes the domain mapping, the operator should re-run the check.

## Host routing and URL behavior

`RestaurantDomainPublicRouter` is the integration point for request resolution. `findForRequest()` looks up the normalized request host; `restaurantForRequest()` requires both verification timestamps, HTTPS, and a published restaurant. `relativeLocationFor()` maps platform `/r/{slug}/...` destinations to custom-host guest paths while preserving query strings.

`EnsureTrustedRestaurantHost` is registered globally in `bootstrap/app.php`. Requests for the configured `APP_URL` host and `APP_TRUSTED_HOSTS` aliases continue through the app. Other hosts must be a registered domain. An unverified registered host is rejected on every route, including `/r/...` and `/q/...`. A verified host may make only the HTTPS TLS proof request until TLS is verified. A TLS-ready host is limited to public guest paths (`/`, `/menu`, `/menus/{slug}`, `/dish/{ulid}`, sitemap, supported pages, media, and `/q/{key}`); platform, admin, and restaurant workspace paths return 404. Forwarded host headers are not used by this feature; configure trusted proxies only when the hosting topology requires them.

`routes/custom-domains.php` holds tenant domain management and custom-host public paths, and is included from `routes/web.php`. `CustomRestaurantPublicController` delegates menu, dish, page, sitemap, and media rendering to the existing public site implementation. `PublicRestaurantSite` builds canonical and internal links against the active custom request host so navigation and media remain on the restaurant domain. The parent integration handles root dispatch and QR short-link redirect behavior in `routes/web.php`.

Printable QR downloads always use the stable platform `/q/{key}` origin, so removing or changing a custom domain does not break printed cards. Guests who enter through a custom hostname stay on its guest paths; public URLs remain tenant scoped across QR redirects. Public URL generation is request-scoped; do not persist a custom host into a shared URL generator or long-running worker state.

Unverified hostname claims expire after 24 hours. An expired claim cannot pass DNS verification; it must be removed and added again to receive a fresh challenge. On a subsequent domain creation, expired pending claims for that tenant and hostname are removed before checking plan capacity and uniqueness. Verified domains do not expire automatically.

## Hostinger staging checklist

1. Add the customer hostname as an addon domain/subdomain mapped to the Laravel public directory in hPanel.
2. Add the displayed TXT ownership record at the authoritative DNS provider and wait for DNS propagation.
3. Verify DNS in the restaurant domain manager.
4. Enable/issue SSL in hPanel and ensure HTTPS serves the Laravel app for that hostname.
5. Verify TLS in the domain manager. Only then will the custom host serve guest pages.
6. Check canonical links, menu navigation, image/media URLs, sitemap, and scan a platform QR code to confirm it redirects into the custom host's guest path.

The site owner still needs to configure Hostinger DNS, addon-domain mapping, SSL, PHP version/extensions, writable Laravel storage, and scheduled tasks for their actual account before production use. No source change can complete those account-level actions.

## Verification

The domain management suite passes (8 tests, 89 assertions). The combined SQLite, MySQL 8.4, and MariaDB 11.8 suites each pass 115 tests and 1,266 assertions. Focused TLS verifier coverage checks the pinned cURL options, bounded write callback, random nonce, and rejection of a static response.
