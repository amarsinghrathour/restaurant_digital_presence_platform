# Stage 0 architecture journal

| Field | Entry |
| --- | --- |
| Review date | 30 November 2026 |
| Baseline | `37b189d` on `main` |
| Status | Blueprint drafted and source anchors checked |
| Deliverable | [Tableleaf architecture](../Project_Architecture_Blueprint.md) |

Reviewed the locked application dependencies, Filament panels, session guards, routing, Eloquent schema, publication model, QR handling, image storage, and existing feature tests. The blueprint records the implemented baseline and identifies the planned stages without implying release completion.

## Handoff

- Stage 1 should preserve the platform guard and add explicit per-membership authorization at every management entry point. Backfill existing memberships using the baseline's access semantics.
- Stage 2 should extend the category and item schema additively. Preserve existing point-in-time price meaning, published visibility behavior, and tenant-safe foreign keys.
- Stages 3–5 should preserve existing permalink contracts and verify them in a browser or on a device. Verify image storage lifecycle independently of QR scan reporting.
- Stage 7 must exercise a database and media restore together. Local Compose only supplies the development database.

Source walkthrough and relative link checks establish the documentation baseline. Runtime verification and integration are tracked in the respective stage journals.
