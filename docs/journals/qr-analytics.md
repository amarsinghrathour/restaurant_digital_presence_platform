# Sprint 5 · QR analytics

`RecordQrScan` records successful resolved GET redirects from original and managed QR links. HEAD requests, unresolved codes, and disabled destinations do not count. The redirect handles analytics failures independently, so a storage error does not interrupt a guest’s request.

## Data and retention

- Each row contains the restaurant, optional managed code, destination type, UTC timestamp, restaurant-local date, coarse device class, and optional referrer hostname. The SQL foreign key requires any managed code to belong to the same restaurant.
- Referrers accept HTTP(S) URLs with validated DNS hostnames. Hostnames are normalized to lowercase; IP literals, full URLs, paths, queries, and user information are excluded.
- A tenant- and day-scoped HMAC of the Laravel session identifier estimates unique browser sessions. No raw session identifier, IP address, or user agent is stored in analytics. Daily keys cannot link one browser across tenants or local dates. Browser cookie behavior and link scanners can affect counts.
- `qr:prune-scans` removes records older than 90 days in up to 20 batches of 1000. It runs hourly and warns when expired rows remain for a later pass. Monitor scheduler runs and backlog if traffic exceeds removal capacity. Hosting and proxy logs have separate retention settings.

## Reporting

Owners and managers open `qr-analytics.index`. They can select 7, 30, or 90 days, group by day or month, and filter by original or named QR code and destination type. A table’s label is shown beside its code name. Monthly unique figures sum daily estimates. Device and referrer breakdowns use the same filtered records; the latter lists the top 12 known domains.

## Verification

`php artisan test --filter=QrAnalyticsTest` passed with four tests and 43 assertions. Coverage includes redirect fail-open behavior, privacy regression, tenant and period scopes, per-day deduplication, and the retention boundary. The Laravel scheduler registers the prune command hourly with overlap protection.
