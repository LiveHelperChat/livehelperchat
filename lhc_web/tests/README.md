# Live Helper Chat — PHPUnit Test Suite

Unified PHPUnit test suite for Live Helper Chat under `lhc_web/tests/`.

## Quick start

```bash
cd lhc_web
composer install

# Reset the test database from tests/fixtures/schema.sql and run all tests
LHC_DB_HOST=127.0.0.1 LHC_DB_DATABASE=testing LHC_DB_USERNAME=root LHC_DB_PASSWORD="" \
  composer test:fresh
```

## Commands

Run from `lhc_web/`:

```bash
composer test            # Run the full PHPUnit suite
composer test:reset-db   # Create/reset the test DB from tests/fixtures/schema.sql
composer test:fresh      # Reset the test DB and run the full suite
```

Run a specific test file, class, or method:

```bash
# Single test file
lib/vendor/bin/phpunit tests/Unit/WebhookIncomingConditionsTest.php

# Single test method (or regex pattern)
lib/vendor/bin/phpunit --filter test_chat_duration

# Specific method in a specific file
lib/vendor/bin/phpunit tests/Unit/CsrfEndpointsTest.php --filter test_user_csrf_token_generation_and_validation
```

## Database configuration & safety

Both the test suite (`Tests\Unit\LegacyTestCase`) and `composer test:reset-db` resolve MySQL connection settings in this order:

1. `LHC_DB_*` environment variables (`LHC_DB_HOST`, `LHC_DB_PORT`, `LHC_DB_DATABASE`, `LHC_DB_USERNAME`, `LHC_DB_PASSWORD`)
2. `lhc_web/settings/settings.ini.php`
3. Local defaults (`127.0.0.1:3306`, user `root`, database `testing`)

Safety guards in `tests/reset-db.php`:
- CLI-only (returns HTTP 403 if accessed over a web server).
- Refuses to wipe a database unless the host is local (`127.0.0.1`, `localhost`, `::1`, `host.docker.internal`) **and** the database name contains `test`. Pass `--force` (or `LHC_ALLOW_DB_RESET=1`) to override.

You can also import a custom SQL fixture:

```bash
composer test:reset-db -- path/to/schema.sql
```

## Layout

```
lhc_web/
├── phpunit.xml
└── tests/
    ├── PrettyPrinterExtension.php
    ├── TestCase.php
    ├── reset-db.php
    ├── Feature/
    ├── Unit/
    │   ├── LegacyTestCase.php
    │   ├── fixtures/
    │   │   └── webhook_payloads.php
    │   └── *Test.php
    └── fixtures/
        └── schema.sql
```
