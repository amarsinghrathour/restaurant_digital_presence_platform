# Tableleaf

Tableleaf is a multi-tenant QR menu application. Platform administrators onboard restaurants and their first owner. Restaurant owners manage categories and dishes, customize a theme, publish their menu, and download a QR code.

## Run locally

Use PHP 8.5 with `pdo_mysql`, Composer, and the PHP extensions required by Laravel and Filament. The local configuration uses MySQL and private local file storage. Docker Compose can start the included MySQL service, or you can use an existing MySQL server.

```sh
composer install
cp .env.example .env
# Set DB_PASSWORD in .env before starting MySQL.
docker compose up -d --wait mysql
php artisan key:generate
php artisan migrate
php artisan platform:admin
php artisan serve
```

On an existing checkout, keep the current `.env` and application key. If you already run MySQL, create the database and application user, set the connection values in `.env`, and skip the Docker Compose command. The platform administrator command prompts for a password without echoing it.

Platform administrator MFA is required by default (`PLATFORM_MFA_REQUIRED=true`). For a local test environment where you want to skip authenticator enrollment, set it to `false`; enable it again for production. If configuration is cached, rebuild or clear the config cache after changing this value.

1. Open [the platform panel](http://localhost:8000/platform) and sign in. Set up an authenticator app when prompted and store the recovery codes securely.
2. Create a restaurant and its owner account. Restaurants can also sign up at [the registration page](http://localhost:8000/app/register) and verify their email before creating an account.
3. Sign in to [the restaurant workspace](http://localhost:8000/app) as the owner. Add menus, categories and dishes, define availability, and preview and publish a theme. Menus can share dishes through placements.
4. Open the published menu or download its SVG QR code. The QR points to a permanent redirect that follows the restaurant's current slug.

Set `APP_URL` to the exact origin used for sign-in and links. For phone testing, use a URL the device can reach. In local development, Laravel’s log mailer writes signup, invitation, and password reset links to the application log. Use an actual mail transport and protect logs in shared environments. Run Laravel’s scheduler in deployed environments to prune expired links.

### External scheduler trigger

If the hosting plan does not provide cron access, an external trigger service can invoke Laravel’s scheduler through this HTTPS-only, POST endpoint once per minute:

```text
POST https://<your-tableleaf-host>/api/operations/scheduler/run
Authorization: Bearer <SCHEDULER_TRIGGER_KEY>
Accept: application/json
```

Generate a unique 256-bit key on a trusted machine with PHP:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Set `SCHEDULER_TRIGGER_KEY` to that value in the private Hostinger `.env` or secret store, and store the same value in the external trigger service’s secret configuration. Never put the key in the URL, source control, or request logs. After changing the environment, run `php artisan config:cache` (or `php artisan config:clear` while diagnosing configuration). Requests without a configured key receive `503`; wrong keys receive `401`; HTTP requests are rejected; the endpoint accepts POST only and is limited to two requests per minute. The endpoint runs `schedule:run`; Laravel runs only tasks that are due. Keep the external trigger on a reliable one-minute interval and alert on non-2xx responses.

### Transactional email configuration

For a typical SMTP provider using STARTTLS, configure the following values in the private Hostinger `.env` or secret store. Use the exact host, port, scheme, credentials, and verified sender address given by your mail provider; implicit TLS commonly uses port `465` and may require `MAIL_SCHEME=smtps` instead of `smtp`.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=<provider-smtp-host>
MAIL_PORT=587
MAIL_USERNAME=<provider-smtp-username>
MAIL_PASSWORD=<provider-smtp-password-or-generated-credential>
MAIL_FROM_ADDRESS=<verified-sender-address>
MAIL_FROM_NAME="${APP_NAME}"
```

Do not leave `MAIL_MAILER=log` in an environment where users must receive registration, invitation, or password-reset messages. Never commit mail credentials or paste them into chat or journals. After setting the values, run `php artisan config:cache`, then send a real registration or password-reset message to a mailbox you control and confirm delivery. Keep public registration disabled until that check succeeds.

### WhatsApp Business integration (Meta Embedded Signup)

WhatsApp automation is an optional restaurant plan feature. Each restaurant connects the WhatsApp Business account and number it owns from **Restaurant workspace → Account → WhatsApp automation**. The app uses Meta's Embedded Signup in the Facebook JavaScript SDK; Laravel exchanges the short-lived authorization code server-side and encrypts the resulting restaurant token in MySQL. Do not place tenant access tokens in `.env`, browser JavaScript, logs or support tickets.

Before testing, complete these steps in Meta:

1. Create a Meta developer app under Tableleaf's verified business portfolio and add the WhatsApp product.
2. Complete Tech Provider verification for onboarding other businesses and request Advanced Access/App Review for `whatsapp_business_management` and `whatsapp_business_messaging`. App-role test users may work before review; external restaurants require the approved app configuration.
3. Create an Embedded Signup configuration for WhatsApp Business Platform onboarding. Copy its configuration ID. Configure the Tableleaf HTTPS origin as an allowed domain and add the exact callback/redirect URLs required by the Meta configuration.
4. Configure the WhatsApp webhook callback URL as `https://<tableleaf-host>/api/webhooks/meta/whatsapp`, subscribe the WhatsApp Business Account to `messages`, and set a random verify token. Meta signs POSTs using the app secret; the endpoint verifies `X-Hub-Signature-256`.
5. Create and get approval for the utility message templates `tableleaf_order_accepted` and `tableleaf_item_ready` (or set the matching template names in config). Keep the language and parameter ordering compatible with the template payload.
6. Add the settings below to the private local/Hostinger `.env`, then run `php artisan config:cache`. Never commit actual credentials.

```dotenv
WHATSAPP_ENABLED=true
WHATSAPP_APP_ID=<Meta app ID>
WHATSAPP_APP_SECRET=<Meta app secret>
WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID=<Embedded Signup configuration ID>
WHATSAPP_API_VERSION=v27.0
WHATSAPP_WEBHOOK_VERIFY_TOKEN=<random webhook verification token>
WHATSAPP_ORDER_ACCEPTED_TEMPLATE=tableleaf_order_accepted
WHATSAPP_ITEM_READY_TEMPLATE=tableleaf_item_ready
WHATSAPP_BILL_READY_TEMPLATE=tableleaf_bill_ready
WHATSAPP_PAYMENT_CONFIRMED_TEMPLATE=tableleaf_payment_confirmed
WHATSAPP_TEMPLATE_LOCALE=en
```

The guest opt-in is unchecked by default. Guests may still order without providing a number or opting in. Guests confirm the entered number is theirs; Tableleaf does not independently verify phone ownership. STOP requests suppress future queued updates; order, kitchen and payment state remain in Tableleaf. Connected guests can send `MENU`, `HOURS`, `STATUS <order number>`, or `WAITER <order number>`. Status and waiter requests require the sender's WhatsApp number and exact restaurant order number to match. Replies are deterministic and only sent within 24 hours of the guest's message. Waiter requests appear under Restaurant workspace → WhatsApp automation → Waiter requests. Unknown questions receive a fixed help menu; the bot does not invent menu, allergen or payment information. The connected restaurant's current plan must grant `whatsapp_automation`. Meta review, approved templates, a reachable public HTTPS webhook and real test business assets are required to exercise live onboarding and delivery. Check Meta's current requirements before rollout: [WhatsApp Business Platform overview](https://developers.facebook.com/documentation/business-messaging/whatsapp/overview/), [Tech Provider requirements](https://developers.facebook.com/docs/development/release/tech-providers/), and [WhatsApp Business Policy](https://whatsappbusiness.com/policy/).

Owners and managers can invite staff from the restaurant workspace. Managers can assign menu editor, pricing manager, and viewer roles. Owners can also assign managers. Staff access is evaluated from the current membership on each request.

## Verify

Tests use MySQL 8.4 and the dedicated `tableleaf_test` database. Never point tests at the application `tableleaf` database because `RefreshDatabase` can drop its tables. The application database stays in `sas-qr-menu-mysql-1` on `127.0.0.1:3306`; tests use a separate disposable service/container `sas-qr-menu-mysql-test-1` on `127.0.0.1:3307`.

Start the isolated test service with:

```sh
docker compose up -d --wait mysql-test
```

The test service creates its own `tableleaf_test` schema and local-only test account. It has no persistent volume and does not require app database or administrator credentials. CI supplies its own isolated MySQL service and credentials. Verify the test connection before running the suite:

```sh
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3307 DB_DATABASE=tableleaf_test DB_USERNAME=tableleaf_test DB_PASSWORD=tableleaf_local_test_only php artisan db:show --database=mysql --no-interaction
```

```sh
php artisan test
```

`phpunit.xml` defaults to MySQL and `tableleaf_test`; CI environment variables can provide the dedicated MySQL endpoint and test credentials. TestCase rejects non-MySQL engines, MySQL versions other than 8.4, and any schema other than `tableleaf_test` before Laravel's database-refreshing traits run.

## Implementation scope

This first vertical slice uses Laravel 13, Filament 5, and server-rendered Blade with progressive search. Restaurant memberships scope management queries. Public media is served from private storage only when it belongs to a visible dish on a published menu. Publishing makes the menu public and applies the current theme draft. Subsequent dish edits are live, while later theme drafts require a new publication.

Public restaurant websites use Blade. Owners and managers can publish branded information pages, configure opening hours and manage optimized images from the restaurant workspace. Upcoming milestones cover the theme studio, analytics, billing, and production deployment to Hostinger shared hosting. Pricing includes variants, discounts, change history, bulk adjustments, and scheduled activation. Run the Laravel scheduler in production so scheduled amounts take effect.

## Engineering documentation

See the [release roadmap](docs/roadmap.md), [architecture blueprint](docs/Project_Architecture_Blueprint.md), and [sprint journal](docs/journals/README.md).

To populate a local public preview, run `php artisan db:seed --class=DemoRestaurantWebsiteSeeder` and visit `/r/tableleaf-demo`. The seeder only runs in local and test environments.
