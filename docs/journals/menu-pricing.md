# Menu pricing journal

## Delivered

- Restaurant pricing has a dedicated workspace at `workspace.pricing.index`. Owners, managers, and pricing managers can access it. Menu editors can set the initial base price when they create a dish through the existing workspace.
- Base prices use the existing `menu_items.price_minor` field. Variants have an independent regular price and optional selling price after discount. Money is stored in integer minor units. A discount can be zero and must be lower than its regular price.
- Price changes write the old and new regular and discount amounts, actor, source, event time, and tenant ownership in the same transaction as the write. Existing prices remain usable from the time of migration. Historical events begin with the first recorded change for a preexisting dish.
- A bulk request accepts up to 100 distinct base or variant targets. Fixed or percentage adjustments apply equally to regular and discounted prices. Percentages round half up once at the final minor unit. Invalid targets and invalid resulting prices roll back the entire request.
- Pending schedules set absolute values and use UTC in the admin UI. The app scheduler runs `pricing:activate-scheduled` every minute. It locks each affected dish, processes due schedules by effective time and then by ID, and records pricing changes only when values differ. Retrying does not duplicate history. Archived dishes and variants are marked skipped. Authorized users can cancel a pending schedule.
- Tenant and dish ownership are enforced in lookups and by composite foreign keys. Archiving a variant keeps its history. Price history restricts hard deletion of its parent, so use the app's archive operations.

## Integration

- Workspace base-price edits call `UpdateRestaurantPrices::updateBase()`. Dish creation can call `recordInitialBase()` within its creation transaction. Subsequent pricing entry points should use the service rather than writing price columns directly.
- Public rendering may eager-load `MenuItem::variants()`. Show the regular amount and optional discounted selling amount from the persisted price columns, using the restaurant currency.
- Configure the Laravel scheduler continuously in deployed environments. The activation command can be run directly to process due work after an outage. Skipped and cancelled schedules stay recorded with their final states.

## Regression checks

The focused suite covers independent prices and discounts, actor history, role and tenant boundaries, all-or-nothing bulk processing, integer rounding, schedules in effective order, retry behavior, archival, and cancellation.
