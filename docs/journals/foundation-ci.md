# Foundation CI journal

| Item | Status |
| --- | --- |
| Owner | Foundation CI |
| Deliverable | `.github/workflows/ci.yml` |
| Trigger | Pull requests and pushes to `main` |
| Runner | Ubuntu 24.04, PHP 8.5, Composer 2 |
| Database | MySQL 8.4 container and a fresh `tableleaf_test` schema per job |

The job validates the Composer manifest and lockfile, installs locked dependencies, checks PHP platform requirements and formatting, then runs the Laravel suite. The test account is scoped to the disposable database. Its fixed password is confined to the test job, and the job generates a fresh Laravel application key. GitHub assigns an available host port to the database service, avoiding conflicts with preinstalled runner services.

The two Actions dependencies are pinned to full commit SHAs. The job has read-only repository permissions and disables checkout credential persistence. No application or production secret is required. [GitHub service containers](https://docs.github.com/en/actions/tutorials/use-containerized-services/use-docker-service-containers), [Checkout v6.0.2](https://github.com/actions/checkout/releases/tag/v6.0.2), [Setup PHP 2.37.2](https://github.com/shivammathur/setup-php/releases/tag/2.37.2).

## Verification

The workflow YAML parsed locally. Composer validation, platform requirements, and Pint passed. On PHP 8.5.6 with a disposable MySQL 8.4 container, the Laravel suite passed all 6 tests and 61 assertions.

## Handoff

Pull request protection is a separate GitHub repository setting. Once the job has completed successfully in GitHub, `PHP 8.5 / MySQL 8.4` is the check to require for `main`. Only a live GitHub run proves runner setup and service readiness.
