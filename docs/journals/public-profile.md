# Sprint 3 handoff · Restaurant profile and page editor

The website editor is a separate Laravel view at `/app/manage/{slug}/website`. Authenticated restaurant owners and managers can edit profile and page settings. Every read and write resolves the restaurant from the user's memberships before checking the appearance capability. Successful changes record the actor in the restaurant audit log without copying contact or page text into the audit payload.

- `restaurant_site_profiles` stores one optional profile per restaurant. Nullable contact fields, guest-facing hours, cuisine, amenities and payment labels leave existing menus and publication state unchanged. Hours use the restaurant's local time, with an earlier closing hour representing the next day. Guest-facing hours are distinct from menu availability.
- `restaurant_site_pages` stores at most one row per restaurant and predefined page type. The guest renderer should show only enabled pages for published restaurants and honor the saved visibility and navigation order.
- Page titles, descriptions and profile fields are plain text. Render them with escaped Blade expressions. Website links are restricted to HTTP(S).
- `DemoRestaurantWebsiteSeeder` can populate a profile and About page for an existing `tableleaf-demo` restaurant. It preserves saved settings and leaves publication unchanged.

The scoped Laravel regression suite covers owner and manager updates, role and cross-tenant denial, profile validation, guest publication state, and escaped page text.
