# Sprint 4 · Theme studio

Owners and managers open the theme studio from the restaurant workspace. The editor uses Blade and keeps all configuration data in the main Laravel application. It offers six presets, five color overrides, layout, typography, header and navigation options, and content visibility controls.

| Operation | Route name | Behavior |
| --- | --- | --- |
| Open editor | `theme-studio.index` | Shows current draft, revision and paginated publication history. |
| Preview | `theme-studio.preview` | POSTs the unsaved form with its CSRF token and renders the guest menu in a same-origin sandboxed iframe. The response is private, no-store and noindex. Validation errors appear in the frame without modifying draft or session form state. |
| Save or publish | `theme-studio.save` | Submits the settings and expected revision. Saving updates the draft. Publishing applies the submitted settings and records a publication. A stale revision returns HTTP 409 before any write. |
| Restore publication | `theme-studio.rollback` | Restores a previous publication owned by the restaurant and creates a new current revision. |

The browser refreshes the preview after a brief pause in editing. The explicit Refresh preview button works without JavaScript. The desktop viewport renders at 1024 CSS pixels and scales to fit the editor. Mobile preview uses up to 392 CSS pixels and fits smaller screens. Preset defaults remain inherited until the user sets an explicit override.

## Verification

`php artisan test --filter=ThemeStudioTest` passed with four tests and 50 assertions, covering authenticated preview, unpublished isolation, contrast validation, stale revisions, rollback history and tenant role checks. `node --check public/js/theme-studio.js`, scoped Pint, and whitespace checks passed. Preview viewport and color picker behavior still need browser verification.
