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

1. Open [the platform panel](http://localhost:8000/platform) and sign in. Set up an authenticator app when prompted and store the recovery codes securely.
2. Create a restaurant and its owner account.
3. Sign in to [the restaurant workspace](http://localhost:8000/app) as the owner. Add categories and dishes, then preview and publish a theme.
4. Open the published menu or download its SVG QR code. The QR points to a permanent redirect that follows the restaurant's current slug.

Set `APP_URL` to a URL reachable by the scanning device before downloading a QR code. A phone cannot reach the development machine using `localhost`.

## Verify

```sh
php artisan test
```

Tests default to in-memory SQLite. To verify against MySQL, create a dedicated `tableleaf_test` database and give a test user access only to that database. Run the suite with `DB_CONNECTION=mysql DB_DATABASE=tableleaf_test DB_USERNAME=tableleaf_test php artisan test` and set the test user’s `DB_PASSWORD` in the command environment. The suite uses `RefreshDatabase`, which can drop tables in the configured test database.

## Implementation scope

This first vertical slice uses Laravel 13, Filament 5, and server-rendered Blade with progressive search. Restaurant memberships scope management queries. Public media is served from private storage only when it belongs to a visible dish on a published menu. Publishing makes the menu public and applies the current theme draft. Subsequent dish edits are live, while later theme drafts require a new publication.

Multi-menu scheduling, price history, richer restaurant pages, React/Inertia integration, analytics, billing, and production deployment are later milestones.

## Engineering documentation

See the [release roadmap](docs/roadmap.md), [architecture blueprint](docs/Project_Architecture_Blueprint.md), and [sprint journal](docs/journals/README.md).
