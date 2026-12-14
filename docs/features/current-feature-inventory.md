# Tableleaf current feature inventory

This document describes features verified in the repository on **14 December 2026**, at commit `15b2836`. It summarizes implemented application behavior; it is not a promise that every restaurant has every capability enabled. Premium ordering features are available only when granted by a restaurant's assigned plan and then enabled in that restaurant's settings.

Tableleaf is a PHP/Laravel application with server-rendered Blade public pages and Laravel/Filament-backed administration. Restaurant and platform administration use separate URLs and authentication guards. The application stores data in MySQL.

## User roles and access

### Platform administrator

- Sign in to the separate platform area at `/platform/login`.
- View restaurants and onboard a restaurant with an owner account.
- Create and manage plan definitions, limits and feature grants.
- Assign plans to restaurants. Each assignment stores a snapshot of plan name, limits, features and expiry; editing a plan later does not silently change existing assignments.
- Review restaurant plan-change requests and approve or reject them. Restaurant requests can include upgrades or scheduled plan changes; approved downgrades are scheduled for the current plan's expiry.
- Review and reply to restaurant support tickets and update ticket status.

### Restaurant owner and staff

Restaurant workspaces live under `/app`. Staff membership is scoped to a restaurant and uses the roles Owner, Manager, Menu Editor, Pricing Manager, Kitchen, Waiter and Viewer. Capabilities differ by role: staff management, menu edits, pricing, appearance, order-status updates, payment handling and serving are separately authorized.

Available account workflows include platform-assisted onboarding, email-verified restaurant registration when the platform setting enables it, account sign-in, password-reset entry, invitation acceptance, staff invitations, invitation resend/revocation, role changes, membership removal, plan viewing/change requests, and support-ticket conversations. Public registration and required platform MFA are both disabled by default in `.env.example`; operators can enable them through environment configuration.

### Guest/customer

Guests can browse a restaurant's public site and menu without an account. Ordering and payment actions are available only if the restaurant has enabled the necessary plan features.

## Restaurant workspace capabilities

### Menu and catalog management

- Create and maintain multiple menus and select a default menu.
- Create and organize categories and dishes; place dishes into menus/categories.
- Manage dish images in the dish workflow.
- Configure dish variants/serving sizes with different prices, such as quarter, half and full portions.
- Edit individual or bulk prices; create and cancel scheduled price changes.
- Set availability windows for menus/categories using the restaurant timezone.
- Configure dietary and allergen information used on guest-facing menu pages.

### Website and brand management

- Edit restaurant profile/contact information and public website pages, including home, menu and about content where configured.
- Upload, preview, update and delete website media; manage the logo and gallery separately from dish/category imagery.
- Select and configure restaurant page sections, preview theme changes, publish theme drafts, review publication history and roll back a prior publication.
- Serve restaurant home/menu/dish/page content on a Tableleaf restaurant path or a configured custom domain.
- Configure custom domains and verify DNS/TLS readiness.

### QR codes and analytics

- Create, edit, activate/deactivate and regenerate QR destinations.
- Route a stable QR key to its configured restaurant, menu, category or table destination; a table QR can open the menu with its associated table.
- Download printable QR assets as SVG, PNG or PDF.
- View QR scan analytics for the restaurant.

### Plans, staff and support

- View the active plan and its expiry, see limits, and request a plan change.
- Configure optional service features only when the active plan grants them.
- Manage tables when table management is included and enabled.
- Invite staff, change supported roles and remove members, within plan staff limits.
- Create support tickets, exchange messages with platform support and follow ticket status.

## Plan-gated table ordering and service

The current plan feature keys and dependencies are:

| Feature | What it enables | Dependency |
| --- | --- | --- |
| `table_management` | Restaurant table records and table QR destinations | None |
| `guest_ordering` | Guests place orders at a selected/QR-associated table | `table_management` |
| `kitchen_display` | Staff kitchen queue and order item status changes | `guest_ordering` |
| `customer_order_tracking` | Guest view of item/order progress | `guest_ordering` |
| `order_receipts` | Configurable thermal order receipts and tax fields | `guest_ordering` |

When these features are active:

- A guest scans a table QR or chooses an active table from the generic menu, adds dishes/variants to a cart, reviews and places the order.
- The order is recorded for restaurant staff/kitchen. Customers cannot cancel a placed order.
- Staff moves ordered portions through preparation, ready and served states. Repeated selections of the same dish, variant and price are grouped into a quantity; partial progress is represented per quantity (for example, one of two portions ready).
- Guests can add another round until the bill is requested. New portions join the existing matching line only when its dish/variant/price snapshot matches; price changes preserve separate snapshots.
- Guests can view order progress through an opaque order link. Restaurant staff use the kitchen queue and payment views.
- A guest can request the bill after all ordered portions have been served, then choose UPI or payment to the waiter. UPI checkout displays a dynamic order amount QR; the guest may upload payment evidence. Restaurant staff reviews evidence and records verified payment.
- Restaurants can configure taxes and extra receipt fields. Thermal receipt downloads are available as PDF, PNG or SVG to guests/staff when receipts are enabled.

## Guest-facing restaurant experience

- Public restaurant homepage with configurable visual sections, identity, restaurant story, featured dishes, category browsing, gallery and visit/contact information according to the published theme/content.
- Public menu and alternate menus, dish detail pages, dish/category images, prices and serving variants.
- Menu search and available dietary filters, where configured by the restaurant.
- Menu/category availability windows and public site pages, media and sitemap.
- Stable QR redirect with scan recording; analytics failure does not prevent customers reaching the configured destination.
- Custom-domain versions of the restaurant site, menu, dish and guest order pages when configured.

## Operational and maintenance capabilities

- Laravel scheduler tasks can be invoked by a secured API-key endpoint for hosting environments without a native cron setup. This endpoint triggers scheduled application tasks; it is not a WhatsApp webhook.
- Hostinger shared-hosting deployment and backup/restore procedures are documented in `docs/deployment/`.
- CI and local test workflows are configured for MySQL 8.4; the repository's mandatory local test workflow uses a separate disposable MySQL test service.
- Email setup and environment variables are documented in `.env.example` and the deployment/readme material.

## Current limits and items not implemented

- WhatsApp Business integration/bot: **not implemented**. It has a product/architecture spike only in [Sprint 34](../journals/sprint-34-whatsapp-automation-spike.md).
- Online payment gateway: **not implemented**. UPI QR initiates a customer payment in a UPI app; the application does not independently verify settlement. Staff must confirm payment.
- Statutory GST/tax invoice certification: **not claimed**. The app can calculate restaurant-configured taxes and print receipts; restaurants remain responsible for their invoice/tax configuration.
- Restaurant reservations, waitlists, delivery dispatch, loyalty, inventory/stock control and marketing campaigns: **not present in the inspected route-backed workflows**.
- Guest accounts, customer profiles and order history: **not present**; guests use order-scoped links.
- Superadmin/restaurant administrative screens are custom Laravel/Blade-backed operations within Filament panels; this inventory does not claim a full Filament CRUD resource for every domain object.
- Premium features may be unavailable because a plan does not grant them, the restaurant has not enabled them, its plan has expired, or the user's role lacks access.

## Verification method and code map

This inventory was reconciled against `php artisan route:list --except-vendor` (141 routes), plan feature definitions, restaurant role capabilities, controllers, models, and the three independent surface reviews recorded in the Sprint 35 journal. This was a read-only documentation audit, not a browser walkthrough or production availability test.

Primary code locations:

- Routes: `routes/web.php`, `routes/catalog.php`, `routes/website.php`, `routes/theme-studio.php`, `routes/qr-codes.php`, `routes/qr-print.php`, `routes/guest-orders.php`, `routes/restaurant-tables.php`, `routes/pricing.php`, `routes/plan-changes.php`, `routes/support.php`.
- Plan gates and limits: `app/Domain/Plans/RestaurantPlanFeatures.php`, `app/Domain/Plans/RestaurantPlanUsage.php`, `app/Models/Restaurant.php`, `app/Models/RestaurantPlan.php`.
- Restaurant role permissions: `app/Domain/Restaurants/RestaurantRole.php`.
- Public views: `resources/views/restaurant-site/`, `resources/views/menu.blade.php`, `resources/views/guest-orders/`.
- Sprint implementation history: `docs/journals/`.

For behavior details and acceptance evidence, consult the linked sprint journals rather than treating this summary as the implementation specification.
