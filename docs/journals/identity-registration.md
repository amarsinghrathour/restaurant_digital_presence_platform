# Restaurant registration and password recovery journal

## Implemented

- `GET /app/register` presents restaurant and owner details. The POST is limited by IP and by normalized email address. An address that already belongs to an account receives the same browser response and receives no signup email. Transport failures preserve the generic response and log only the opaque registration ID.
- The email contains a Laravel-signed link with a random registration ID and a 30-minute lifetime. Its origin comes from `APP_URL`. The URL carries no names or email addresses.
- Opening the link shows a password form and does not create an account. A signed, CSRF-protected confirmation POST locks and consumes the pending row in the transaction that creates the workspace, owner, membership, verified email timestamp and audit event. Unique database keys reject simultaneous claims for the same email or slug.
- The restaurant Filament panel uses its native password broker, reset page and notifications. Reset requests require the canonical origin configured in `APP_URL`. Unknown emails and accounts without restaurant panel access see the same response as valid accounts.
- The platform onboarding entry point remains available and uses the same restaurant creation service.

## Validation

The feature suite covers verified signup, account creation only after confirmation, short, null-containing, and overlong passwords, mail transport failure, altered and expired links, replay, duplicate emails and slugs, native reset, and noncanonical reset hosts. Local evidence comes from the Laravel HTTP and Livewire test helpers with the notification dispatcher faked.

## Operations handoff

Set `APP_URL` to the external HTTPS origin, including a nondefault port when applicable. Applications behind TLS termination need the correct trusted proxy settings so the reset request sees that external origin. Configure a real transactional mail transport before public signup. Notifications currently send synchronously; no persistent queue worker is required. Keep the scheduler running to remove expired pending registrants. Redact signed-link query strings from access logs. Verify mail delivery in staging with a mailbox controlled by the release team.

The implementation uses Laravel's signed-route validation and Filament's built-in recovery components. [Laravel signed URLs](https://laravel.com/docs/13.x/urls#signed-urls), [Filament authentication](https://filamentphp.com/docs/5.x/users/overview#authentication-features).
