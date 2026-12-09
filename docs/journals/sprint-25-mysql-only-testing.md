# Sprint 25 — MySQL-only local test workflow

## Scope and acceptance

Make MySQL 8.4 the enforced test engine for this repository, default PHPUnit to a dedicated test schema, and prevent destructive tests from reaching the application database.

- `php artisan test` defaults to MySQL 8.4 at `127.0.0.1:3307` and schema `tableleaf_test`.
- Test setup rejects SQLite, other database engines, and any schema other than `tableleaf_test` before Laravel's `RefreshDatabase` and migration traits run.
- The existing app schema `tableleaf` remains isolated from test migrations.
- `AGENTS.md`, PHPUnit configuration, README setup, and this journal give one consistent testing workflow.
- Run the focused and full test suites against the disposable MySQL test container before completing the stage.

## Owners and decisions

- Principal engineer `/root`: guard/configuration, docs, integration, final MySQL test and push.
- MySQL workflow audit `/root/mysql_workflow_audit`: read-only audit of CI, PHPUnit, and compose behavior.
- MySQL test review `/root/mysql_test_review`: read-only schema safety and grant review.
- The existing app container is `sas-qr-menu-mysql-1`, MySQL 8.4.11, published at `127.0.0.1:3306`. Its `tableleaf` user has no admin privileges; this schema is never used for tests.
- Added a separate `mysql-test` Compose service at `127.0.0.1:3307` with its own non-persistent `tableleaf_test` schema and test-only account. PHPUnit defaults to this local service; CI values override the local endpoint and credentials.

## Verification and handoff

- Repository PHPUnit configuration previously forced in-memory SQLite. It now defaults to MySQL and `tableleaf_test`.
- `Tests\TestCase::setUpTraits()` checks the active PDO driver and database name before parent setup can execute refresh/migration traits.
- Verified both containers are healthy and isolated: app schema `tableleaf` remains at 33 tables; the test service runs MySQL 8.4.11 with the dedicated `tableleaf_test` database. No app admin credentials are needed.
- The pre-migration test guard rejected `DB_DATABASE=tableleaf` before `RefreshDatabase` ran.
- Focused order, tax, receipt, settings, and workflow presentation suite on MySQL 8.4.11: **23 tests / 268 assertions passed**.
- Full PHPUnit suite on MySQL 8.4.11: **227 tests / 2,270 assertions passed**.
- `vendor/bin/pint --dirty --format agent`, `php -l tests/TestCase.php`, PHPUnit XML parsing, and `git diff --check` passed.
- Independent QA disposition: `/root/mysql_rule_qa` passed. Confirmed MySQL 8.4 isolation, CI environment overrides, and that the connection/schema/version guard runs before migration traits. No blocker.
- Implementation and rule commit pushed: [`906a9ef`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/906a9ef).
