# Sprint 4 · Theme studio

Started 2026-12-01 from `42c4f26`.

| Engineer | Assignment |
| --- | --- |
| Theme data | Versioned preset normalization, validation, publication history, audit and revision locks |
| Studio | Blade editor, mobile and desktop iframe, preview, draft save and rollback actions |
| Guest renderer | Site and menu presentation, visual settings and visibility, preset compatibility |
| Principal | Workspace entry point, shared public preview, tenant-scoped preview images, legacy flow coverage, release gate |

The existing theme fields remain the fast public read path. New publications and restores write immutable history, and the restaurant revision prevents stale forms from overwriting newer work. Six versioned presets share the Laravel guest renderer. Private iframe previews show values from the editor without saving or exposing drafts. Existing public menu and QR destinations remain stable.

## Release checks

Run preset and rollback tests against both SQL engines. Check the original theme flow through the new editor, including owner/manager roles, cross-tenant requests, an unpublished restaurant, and the visible content of a private preview. Verify keyboard controls and responsive frame sizes in a browser.

## Handoffs and browser evidence

- [Publication and rollback](theme-publication.md)
- [Editor and preview](theme-studio.md)
- [Guest rendering](theme-guest-rendering.md)

The owner demo signed into the real Filament workspace. In the studio, keyboard toggling selected the 1024px desktop frame and returned to mobile. The private frame applied the unsaved Garden preset and displayed the preview marker. Automated checks separately verify that drafts and hidden descriptions stay out of guest responses, and that unauthorized or stale writes fail.

## Verification evidence

- `vendor/bin/pint --dirty --format agent` completed cleanly.
- `php artisan view:cache` and `php artisan view:clear` completed successfully.
- `node --check public/js/theme-studio.js` completed successfully.
- Full PHPUnit suite passed on MySQL 8.4: 77 tests, 895 assertions.
- Full PHPUnit suite passed on MariaDB 11.8: 77 tests, 895 assertions.
- Browser smoke verified owner access, theme studio preview, desktop and mobile controls, keyboard operation, and no horizontal overflow at 390 px.

## Verification evidence

- `vendor/bin/pint --dirty --format agent` completed cleanly.
- `php artisan view:cache` and `php artisan view:clear` completed successfully.
- `node --check public/js/theme-studio.js` completed successfully.
- Full PHPUnit suite passed on MySQL 8.4: 77 tests, 895 assertions.
- Full PHPUnit suite passed on MariaDB 11.8: 77 tests, 895 assertions.
- Browser smoke verified owner access, theme studio preview, desktop and mobile controls, keyboard operation, and no horizontal overflow at 390 px.
- GitHub Actions completed successfully for `17d0ef9`: [run 46686568262](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46686568262).
