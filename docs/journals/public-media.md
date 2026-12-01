# Sprint 3 website media handoff

The website media library stores normalized WebP files on the private Laravel disk. Restaurant owners and managers can assign a logo, cover photo, one category photo per category, up to eight photos per dish, and up to 30 gallery photos. Images have editable alternative text and sort position. Logo, cover, and category uploads replace their previous image without reusing its public identifier.

## Entry points and storage

- `site.media.index` opens the website image editor. Preview, upload, metadata edits, and deletion are authorized inside the current restaurant.
- `site.media.show` delivers a restaurant-scoped image key. A published restaurant may serve its logo and cover. Gallery images require an enabled gallery page, category images require current category visibility, and dish images require at least one visible category placement.
- `RestaurantSiteImage::forRestaurant($restaurant)` scopes model queries. Public templates render `publicUrl($restaurant)` with the recorded width, height, and alternative text.
- The migration adds composite restaurant/subject foreign keys for category and dish associations. Logo and cover replacements, category replacements, and photo count limits are serialized on the restaurant row. File paths contain an opaque ULID. The original uploaded bytes and filename are discarded.
- GIF, SVG, files over 5 MiB, and inputs over 12 megapixels are excluded. Logos are capped at 600 pixels on the larger edge. Other images are capped at 1,600 pixels. Laravel and GD run in PHP and require GD with WebP support on the hosting account.

## Verification

`php artisan test --filter=RestaurantSiteMediaTest` covers normalization and dimensions, private previews, publish/unpublish access, singleton replacement, metadata edits, removal, gallery enablement, archived content, cross-tenant access, and rejection of SVG and insufficient roles.

Verify GD WebP support during Hostinger preflight. Keep the new private media directory in backups. A failed filesystem deletion or direct database cascade can leave an unreferenced file, so operators should reconcile private files periodically when adding storage retention tooling. The sprint leaves existing dish image paths compatible.
