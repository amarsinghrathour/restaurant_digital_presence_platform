# Sprint 5 handoff · Managed QR destinations

QR management lives at `/app/manage/{slug}/qr-codes`. Restaurant owners and managers can create and edit codes, deactivate them, restore them, or replace the public link. Writes hold the restaurant row lock, recheck the current staff role, and record the actor and code ID in the restaurant audit log.

A new code gets a unique ULID when created. Edits and activation changes preserve the key. Regeneration replaces it so the old printed link returns 404. A restore re-enables the current key. The original `restaurants.qr_key` remains valid and follows the restaurant's current default menu. A restaurant slug change leaves either source URL intact.

| Destination | Guest behavior |
| --- | --- |
| Default menu | Opens the restaurant's current default menu |
| Specific menu | Opens the assigned enabled, currently available menu |
| Category | Opens the assigned category anchor if the category has dishes and both the category and its menu are available |
| Table | Opens a chosen menu or the default menu and carries the escaped table label in the URL |

Guest routes require a published restaurant and an active managed code. Selecting an archived, disabled, cross-tenant, or unavailable destination does not expose a menu. The editor accepts six-digit hex colors and requires a darker foreground with at least 4.5 to 1 contrast. Logo use requires a restaurant logo at save time. Removing the website logo later leaves the code usable without it.

The standalone management views link to print and export actions and the restaurant analytics panel. `DemoRestaurantQrSeeder` can register a table code for an existing `tableleaf-demo` in local and test environments.

The focused feature checks cover all code management actions, role and tenant isolation, a composite foreign key check, color and logo validation, table context, original links, category visibility and schedules.
