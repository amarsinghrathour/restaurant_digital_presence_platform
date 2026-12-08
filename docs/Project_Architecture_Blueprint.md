# Tableleaf architecture

Baseline reviewed on 30 November 2026 at commit `37b189d`. Tableleaf is a modular Laravel monolith with two administration panels and a public restaurant menu. This document describes the implemented baseline first, followed by the intended release stages.

## Application boundaries

```mermaid
flowchart LR
    PlatformAdmin["Platform administrator"] --> Platform["Platform administration and support inbox"]
    RestaurantUser["Restaurant team member"] --> Workspace["Restaurant workspace and support tickets"]
    Guest["Restaurant guest"] --> Public["Public menu, media and QR routes"]

    subgraph App["Laravel application"]
        Platform --> Onboarding["OnboardRestaurant"]
        Platform --> Plans["Plan catalogue and assignment"]
        Platform --> Support["Ticket resolution"]
        Workspace --> Management["RestaurantWorkspaceController"]
        Workspace --> Support
        Management --> Themes["MenuTheme and publication state"]
        Public --> Themes
        Onboarding --> Models["Eloquent models and relationships"]
        Plans --> Models
        Support --> Models
        Management --> Models
        Public --> Models
    end

    Models --> DB["MySQL 8.4"]
    Management --> Files["Private image storage"]
    Public --> Files
```

The locked dependencies include Laravel 13, Filament 5, Livewire through Filament, Endroid QR Code 6, and PHPUnit 12. PHP 8.5 with `pdo_mysql`, GD and the extensions required by Composer is the development environment. The public restaurant homepage, pages, menu and dish details use a shared server-rendered Blade layout and static CSS. The platform and restaurant admin use separate Filament panels inside the same Laravel application. Public search and dietary filters use regular GET forms.

| Boundary | Entry point | Implementation |
| --- | --- | --- |
| Platform administration | `/platform`, `/platform/plans`, `/platform/plan-requests`, `/platform/support` | Platform routes use the platform guard and check platform-admin status; configured MFA is enforced by the panel and privileged operations. Platform pages support onboarding, plan catalogue/assignment, upgrade/downgrade review, scheduled plan changes, and support ticket resolution. |
| Restaurant administration | `/app` and `/app/manage/{slug}` | The restaurant panel uses the web guard. The workspace loads restaurants through the authenticated user's memberships. Category, dish, theme, QR and support-ticket operations use server-rendered Laravel pages and scoped controllers. |
| Public reading | `/r/{slug}/menu` and `/r/{slug}/media/{file}` | Laravel resolves a published restaurant and applies category and item visibility checks before rendering HTML or serving an image. |
| QR redirection | `/q/{key}` | The QR key resolves a published restaurant and redirects to its current slug. A downloaded SVG embeds the absolute redirect URL derived from `APP_URL`. |
| Console and health | `php artisan platform:admin`, `/up` | The console provisions a platform administrator. Laravel supplies the health endpoint. |

Source anchors include [routing](../routes/web.php), [platform panel](../app/Providers/Filament/PlatformPanelProvider.php), [restaurant panel](../app/Providers/Filament/RestaurantPanelProvider.php), [onboarding](../app/Domain/Restaurants/OnboardRestaurant.php), and [workspace management](../app/Http/Controllers/RestaurantWorkspaceController.php).

## Identity and audit

Verified signup starts at `/app/register`, sends a short-lived email link, and creates an owner membership only after the recipient confirms it. Staff invitations are managed under `/app/staff/{slug}`. The stored invitation uses a token digest and acceptance runs under a database transaction. Owner and manager capabilities determine which roles can be assigned, and staff revocation takes effect on the next request. Restaurant password recovery uses the configured application origin.

Platform onboarding and membership mutations write tenant-scoped audit entries in the same transaction as the underlying change. Audit details contain record identifiers and roles. Encrypted sessions protect sensitive link references at rest. Run the Laravel scheduler for expired-registration cleanup and configure request logging to redact verification and invitation URLs. See the [identity sprint journal](journals/sprint-01.md) for evidence and remaining environment checks.

## Data and tenant isolation

A single MySQL schema stores all restaurants. `restaurant_user` links users to restaurants and its composite primary key prevents duplicate memberships. The identity sprint adds an explicit role to each membership. Legacy memberships keep owner access. Restaurant writes resolve the current role per request and distinguish menu edits, existing price changes, appearance, and staff management.

```mermaid
erDiagram
    USERS ||--o{ RESTAURANT_USER : holds
    RESTAURANTS ||--o{ RESTAURANT_USER : grants
    RESTAURANTS ||--o{ MENU_CATEGORIES : owns
    RESTAURANTS ||--o{ MENU_ITEMS : owns
    MENU_CATEGORIES ||--o{ MENU_ITEMS : contains
    RESTAURANT_PLANS ||--o{ RESTAURANTS : assigned
    RESTAURANTS ||--o{ SUPPORT_TICKETS : owns
    SUPPORT_TICKETS ||--o{ SUPPORT_TICKET_MESSAGES : contains
    USERS ||--o{ SUPPORT_TICKET_MESSAGES : authors
```

Restaurant-scoped queries establish which rows an actor may reach. For example, the workspace controller obtains the restaurant from `$request->user()->restaurants()` and a requested dish from `$restaurant->items()`. A submitted category ID must belong to the resolved restaurant and reference an active category. MySQL also enforces the composite relationship from each item to the category's `(restaurant_id, id)` pair. This relationship protects the data even when a write occurs outside HTTP validation.

Plan assignments copy the plan name, description, term length, and limits into `restaurants.restaurant_plan_snapshot`; `restaurants.plan_expires_at` records the active term end. Limit enforcement reads the snapshot instead of the mutable plan catalogue and blocks new plan-limited resources after expiry. Restaurant owners/managers submit tenant-scoped plan requests; superadmin approval applies upgrades immediately and freezes approved downgrades for activation at expiry. The scheduled command locks both records and verifies the source plan and expiry before applying the frozen snapshot, cancelling stale schedules after reassignment. Support ticket queries resolve restaurant context from the authenticated user's membership and filter every ticket by that restaurant. Platform replies and status changes use the separate platform guard and append to the ticket's message history.

`OnboardRestaurant` creates the user, restaurant, and membership in one transaction. Restaurant slugs are unique. The restaurant QR key is a unique ULID generated at creation and stays stable across slug changes. Categories and dishes support soft deletion. Dish prices are stored as integral minor units, and the existing editor parses prices using decimal string components. The restaurant currency currently defaults to INR.

See the [core schema migration](../database/migrations/2026_11_30_000001_create_restaurant_tables.php) and [restaurant model](../app/Models/Restaurant.php).

## Publication, media and QR behavior

```mermaid
sequenceDiagram
    actor Owner as Restaurant user
    participant App as Laravel
    participant DB as MySQL
    actor Guest as Restaurant guest

    Owner->>App: Save draft or publish theme
    App->>DB: Save draft and, on publish, update public settings
    Guest->>App: GET /q/{key}
    App->>DB: Resolve published restaurant by QR key
    App-->>Guest: Redirect to the current menu URL
    Guest->>App: GET /r/{slug}/menu
    App->>DB: Fetch published settings and visible categories
    App-->>Guest: Render menu HTML
```

The theme studio validates preset, palette contrast, layout, typography and visibility options before storing versioned JSON. `MenuTheme` resolves legacy and current defaults. Drafts and authenticated previews preserve the public theme. Publishing or restoring locks the restaurant row, compares the submitted revision, updates public state and appends an audit entry and publication snapshot. Category and dish edits are live for published restaurants. A dish marked unavailable can appear with its availability state. A soft-deleted dish and a disabled category are filtered from the public menu.

Uploaded dish images are stored on the local private disk under `restaurants/{id}/`. A public media request must match a current item image in an enabled category of the published restaurant. The current storage operation writes the new file before updating the dish, removes the new file if the database write throws, and deletes the previously referenced file after a successful replacement. Changes to storage should preserve references to current files and support cleanup of abandoned objects. Menus, site pages, media and QR redirects have separate rate budgets. Image and QR redirect responses request that clients avoid caching them.

Source anchors include [theme presets](../app/Domain/Themes/MenuTheme.php), [public menu template](../resources/views/menu.blade.php), [theme editor assets](../public/js/theme-studio.js), and [filesystem configuration](../config/filesystems.php).

## Guest websites

[Public restaurant site data](../app/Domain/Restaurants/PublicRestaurantSite.php) provides the brand, enabled navigation, canonical metadata and structured data for shared Blade pages. [Public menu visibility](../app/Domain/Restaurants/PublicMenuVisibility.php) combines menu and category schedules once per request for menu, dish and media access. Dish details use stable ULIDs. The optimized image library stores WebP files outside the public document root and applies publication and placement checks before streaming them. The website admin can modify profiles, content and images from the workspace.

## Maintenance guide

- Add authorization at the entry point for every operation, including AJAX, jobs, admin actions and direct routes. Resolve the restaurant through membership or approved public identifiers. Apply tenant filters to resource lookup, foreign IDs and storage keys.
- Keep input validation at the HTTP or Filament boundary. Place reusable and transactional business changes under `app/Domain`. Use Eloquent relationships for normal reads and writes. Update database constraints when introducing a relationship between tenant-owned records.
- Use additive migrations to extend deployed tables. Add or backfill fields before requiring them, especially role, menu, price and publication fields. Keep test fixtures for older data and run migrations against MySQL before staging.
- Treat existing menu and QR URLs as public interfaces. A public frontend migration must preserve useful status codes, direct access, mobile rendering, and unpublished resource filtering. Extend public page routing explicitly and preserve existing QR redirects.
- Put visitor-facing content and design changes under public views and assets. Keep domain validation independent of rendering. Theme editor preview and menu rendering should agree on supported preset defaults and stylesheet inputs.
- Keep private file reads behind authorization or publication checks when adding object storage. Preserve database and media consistency when designing backup, restore and retention.
- Introduce asynchronous integrations where a stage needs them. Define the data owner, retry behavior, tenant context and idempotency guarantees before adding workers or webhooks. Existing feature operations are synchronous.
- Update this document when an entry point, tenancy invariant, data dependency, or deployment requirement changes. Keep sprint work and evidence in the engineering journals.

## Verification and deployment

The [restaurant flow tests](../tests/Feature/RestaurantFlowTest.php) cover onboarding, edit and publication operations, exact price conversion, private media before publication, QR behavior after a slug change, and representative cross-tenant requests. Tests default to in-memory SQLite for local feedback. Run the release checks against a dedicated MySQL database because SQLite cannot establish MySQL compatibility. Follow [local setup instructions](../README.md) for PHP, Composer, MySQL and a platform administrator.

The [Compose file](../compose.yaml) starts a development MySQL service with a loopback port and persistent volume. Laravel stores data such as sessions, cache and queue state according to the local environment settings. The image disk also requires persisted storage. The current repository baseline has no defined production hosting topology. Production readiness requires establishing TLS, trusted routes and URLs, secret storage, shared durable media, monitoring, backups and tested restores, with staging evidence recorded before launch.

## Planned evolution by stage

| Stage | Intended deliverable and verification |
| --- | --- |
| 0 · Foundation | Record architecture and sprint state and establish reproducible checks with MySQL. Preserve the initial end-to-end slice. |
| 1 · Identity and tenancy | Introduce authenticated ownership lifecycle, tenant staff roles and invitation or registration flows. Test every route and action by role, membership and platform guard. |
| 2 · Menu and pricing | Add multiple menus, variants, price history, and availability schedules. Backfill existing menus and verify monetary accuracy, time zones and concurrent changes. |
| 3 · Public site | Add branded restaurant pages rendered by Laravel Blade, with separate platform and restaurant Filament views. Verify published-only reads, responsive layouts, accessibility, metadata and direct URL navigation. |
| 4 · Themes | Expand the theme studio with disciplined versioning, previews and publication. Verify preview fidelity, contrast and supported older configuration versions. |
| 5 · QR and analytics | Add QR destinations and printable assets for tables and other targets, plus privacy-conscious scan reporting. Verify existing keys, redirects and analytics aggregation. |
| 6 · Plans, domains and support | Manage plan offers and assigned snapshots, enforce limits, verify custom domains, and support restaurant ticket conversations with platform-admin resolutions. Payment collection remains outside this platform. Verify snapshot backfills, tenant isolation and status transitions. |
| 7 · Production | Build and deploy to staging, exercise backup and recovery, benchmark customer and admin flows, and document daily operations, incident response and rollback. Record launch evidence before declaring readiness. |
