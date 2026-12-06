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

Owners and managers can invite staff from the restaurant workspace. Managers can assign menu editor, pricing manager, and viewer roles. Owners can also assign managers. Staff access is evaluated from the current membership on each request.

## Verify

```sh
php artisan test
```

Tests default to in-memory SQLite. To verify against MySQL, create a dedicated `tableleaf_test` database and give a test user access only to that database. Run the suite with `DB_CONNECTION=mysql DB_DATABASE=tableleaf_test DB_USERNAME=tableleaf_test php artisan test` and set the test user’s `DB_PASSWORD` in the command environment. The suite uses `RefreshDatabase`, which can drop tables in the configured test database.

## Implementation scope

This first vertical slice uses Laravel 13, Filament 5, and server-rendered Blade with progressive search. Restaurant memberships scope management queries. Public media is served from private storage only when it belongs to a visible dish on a published menu. Publishing makes the menu public and applies the current theme draft. Subsequent dish edits are live, while later theme drafts require a new publication.

Public restaurant websites use Blade. Owners and managers can publish branded information pages, configure opening hours and manage optimized images from the restaurant workspace. Upcoming milestones cover the theme studio, analytics, billing, and production deployment to Hostinger shared hosting. Pricing includes variants, discounts, change history, bulk adjustments, and scheduled activation. Run the Laravel scheduler in production so scheduled amounts take effect.

## Engineering documentation

See the [release roadmap](docs/roadmap.md), [architecture blueprint](docs/Project_Architecture_Blueprint.md), and [sprint journal](docs/journals/README.md).

To populate a local public preview, run `php artisan db:seed --class=DemoRestaurantWebsiteSeeder` and visit `/r/tableleaf-demo`. The seeder only runs in local and test environments.
