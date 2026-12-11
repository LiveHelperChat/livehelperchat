# Live Helper Chat — PHPUnit Test Suite

Unified PHPUnit test suite for Live Helper Chat, merging all unit and integration tests under `lhc_web/tests/`.

## Layout

```
lhc_web/
├── phpunit.xml
└── tests/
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

## Setup

Install Composer dev dependencies (PHPUnit and Mockery):

```bash
cd lhc_web
composer install
```

Database-backed tests (extending `Tests\Unit\LegacyTestCase`, plus `ProactiveInvitationFilterTest`) expect a MySQL database imported from `tests/fixtures/schema.sql`. From `lhc_web/`, run:

```bash
composer test:reset-db
```

This creates the database if it does not exist and imports `tests/fixtures/schema.sql` using the same connection settings as the test suite (`LHC_DB_*` environment variables, falling back to `lhc_web/settings/settings.ini.php`, then local defaults). For safety, it only runs from CLI and refuses to reset non-local hosts or databases whose name does not contain `test` unless `--force` (or `LHC_ALLOW_DB_RESET=1`) is passed. You can also pass a custom SQL file:

```bash
composer test:reset-db -- path/to/schema.sql
```

Configure the database connection via `lhc_web/settings/settings.ini.php` (copied from `settings.ini.default.php`) or override it via environment variables without modifying local settings:

```bash
LHC_DB_HOST=127.0.0.1 \
LHC_DB_PORT=3306 \
LHC_DB_DATABASE=testing \
LHC_DB_USERNAME=root \
LHC_DB_PASSWORD=password \
composer test:fresh
```

## Running

From `lhc_web/`:

```bash
lib/vendor/bin/phpunit
```

Or via Composer:

```bash
# Run the test suite
composer test

# Reset the test database only
composer test:reset-db

# Reset the test database and run the test suite
composer test:fresh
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
