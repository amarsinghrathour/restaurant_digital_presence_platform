# Menu availability implementation handoff

## Integration

- `MenuAvailability::available()` evaluates one menu or category. `availableFor()` evaluates a batch and returns results keyed by `MenuAvailability::key()`. Inputs use a single optional instant for consistent comparisons across a request.
- Public rendering combines availability with the restaurant publication and menu/category enabled states. Media must have at least one visible placement in a scheduled menu and category at the request instant.
- Owner, manager and menu editor can manage schedules from `availability.index`. Controllers resolve the requested restaurant through the web user's memberships and scope all subjects and window IDs to that tenant. Add, remove and time-zone changes write a restaurant audit event in the same transaction.
- Migration `000009` adds a restaurant IANA time zone default of `Asia/Kolkata` and creates `availability_windows`. Both menu and category foreign keys use the parent restaurant ID to protect tenant boundaries. The default time zone preserves the initial INR assumption and can be changed in administration. Existing data with no rules remains available whenever enabled.

## Schedule semantics

1. Weekly windows recur by ISO weekday in the restaurant's local calendar. Adding the first weekly rule makes the subject unavailable outside all weekly windows. A subject without weekly rules defaults to all-day availability outside dated overrides.
2. The local start is inclusive and the end is exclusive. An end smaller than the start spans midnight. Use `24:00` for end-of-day midnight and for full-day windows.
3. A dated override replaces weekly windows and any carry from the previous evening for that local date. An override can be a full-day closure or several opening windows. A dated opening can carry into the next day if that day has no override. A previous-day closure suppresses the previous day's weekly carry into the current day.
4. The evaluation compares local wall-clock values. A repeated DST hour matches both occurrences. A nonexistent hour has no matching instants. Changing the restaurant time zone reinterprets rules in the new local clock. The persisted date and clock fields are not converted.
5. Reads query all weekly windows plus exceptions for today and yesterday. The public renderer evaluates the schedule at request time. A future cache must expire or revalidate at schedule boundaries before serving public dishes and media.

## Verification

`php artisan test --compact tests/Feature/MenuAvailabilityTest.php` covers local-clock boundaries, both DST transitions, dated precedence, authorization and foreign-key tenant protection, and the public menu/media intersection. The focused SQLite run passed with six tests and 61 assertions. MySQL and combined upgrade verification are part of the principal's Sprint 2 release gate.
