# Stage 1 restaurant role journal

## Implemented

The `restaurant_user.role` column records the role on each membership. Existing memberships and pre-existing attach calls default to owner to preserve their workspace access. Invitation and onboarding code should set the intended role explicitly. The role is resolved from the current membership for each write.

| Capability | Owner | Manager | Menu editor | Pricing manager | Viewer |
| --- | --- | --- | --- | --- | --- |
| View workspace and download QR | Yes | Yes | Yes | Yes | Yes |
| Edit category or dish content and archive a dish | Yes | Yes | Yes | — | — |
| Set the initial price of a new dish | Yes | Yes | Yes | — | — |
| Change an existing dish price | Yes | Yes | — | Yes | — |
| Edit or publish appearance | Yes | Yes | — | — | — |
| Access staff administration | Yes | Yes | — | — | — |

The pricing form sends only a price. Its server path validates and saves only that field. The menu editing form omits the price of an existing dish for menu editors, and the server rejects any existing-price input from that role. Restaurant and resource lookups remain scoped to authenticated relationships.

## Verification and handoff

`RestaurantAuthorizationTest` checks legacy owner defaults, manager publishing, scoped menu and pricing updates, uploaded files on the pricing path, viewer read access, and different or changed roles across memberships. `RestaurantFlowTest` remains the cross-tenant and public publication regression suite.

Use `User::restaurantRole(Restaurant $restaurant)` and the enum capability methods when adding tenant writes. Define separate checks when a feature needs finer permissions, such as preventing managers from granting owner access. The workspace links to the staff screen as soon as its named route is available.
