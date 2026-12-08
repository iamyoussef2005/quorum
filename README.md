# Quorum

A multi-tenant double-entry ledger and wallet API built with Laravel 12 and PHP 8.2+. It records deposits, withdrawals, transfers, escrow reservations, and currency exchanges, with a local dashboard for exploring the resulting entries.

This is a portfolio engineering project using synthetic funds. It demonstrates transaction boundaries, tenant isolation, row locking, retry semantics, and failure recovery. It does not connect to banks or payment networks.

## What the engine guarantees

- Every journal has at least two positive entries and equal debit and credit totals.
- Ledger entries, cached balances, and the audit record are written in one database transaction.
- Every participating account belongs to the journal tenant and matches its currency.
- Account locks are acquired by ascending ID; multi-journal operations lock their complete account set first.
- A hold moves funds into escrow. Capture settles once; partial capture refunds the remainder; void and scheduled expiry return the reservation.
- Financial API requests require `X-Idempotency-Key`. A result and its financial writes commit together; retries with the same method, URI, and body replay the original response. Different requests using the same key are rejected.
- FX uses decimal arithmetic and half-up rounding to minor units. The source journal splits the debit between a clearing wallet and a fee wallet; the target journal settles the destination currency.
- Webhook jobs are dispatched after the outer transaction commits. Deliveries use HMAC-SHA256 and bounded retries.

These guarantees have limits: see [architecture and decisions](docs/architecture.md).

## Local setup

Requirements: PHP 8.2+ with PDO SQLite (or PostgreSQL), mbstring, XML, curl, and Composer.

```sh
git clone https://github.com/iamyoussef2005/quorum.git
cd quorum
composer install
```

Copy `.env.example` to `.env` (`cp` on Unix, `Copy-Item` in PowerShell), then:

```sh
php artisan key:generate
php -r "is_file('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan serve
```

Set `LEDGER_DEMO_ENABLED=true` in `.env` to open the local dashboard at `http://127.0.0.1:8000`. The demo is disabled by default and refuses to run in production. Each browser session gets a separate synthetic tenant, created automatically on its first visit. Use only synthetic data in this local environment.

The seed prints a newly generated demo API key. Running the seed again preserves existing journals and balances. To test webhooks and expiry processing, run these in separate terminals:

```sh
php artisan queue:work --queue=webhooks,default
php artisan schedule:work
```

The dashboard uses local CSS and vanilla JavaScript, with system fonts. It does not load CDN assets or require an npm build. The Vite scaffold remains available for future frontend work.

## Try the interactive demo

The overview has a guided three-step tour:

1. Transfer **USD 75** from Alice to Bob. Inspect the journal to see the credit and matching debit.
2. Reserve **USD 200**, then capture **USD 150** for Northstar Hotel. The remaining **USD 50** returns to Alice automatically, in its own journal.
3. Exchange **USD 100** to Bob's EUR wallet. Review the live server quote and fee before committing, then inspect both currency legs.

The journal explorer supports description/reference search and type filters. Accounts have statements showing the latest 50 entries. The insufficient-funds example demonstrates rejection without moving money. **Reset demo** restores only your session's opening balances and clears its synthetic history; it cannot reset the seeded API tenant or another session. Browser mutations send idempotency keys and require CSRF protection.

The sandbox uses HTTP results rather than WebSockets and queues no broadcast or webhook jobs. Sessions are intentionally local-only; this is not yet a hosted public demo. It can be used with either SQLite or PostgreSQL.

## Explore the API

Interactive documentation: `http://127.0.0.1:8000/docs/api` in the local environment.

1. `POST /api/v1/tenants` with `{"name":"Demo Payments"}` to receive an API key once.
2. Send it as `X-Api-Key` on ledger requests.
3. Create two USD asset accounts and a USD clearing account. For synthetic funding, enable overdraft on the clearing account with an explicit limit.
4. Deposit from the clearing account and transfer between wallets, using a new `X-Idempotency-Key` for each intended operation.
5. Repeat the exact transfer request with the same key. It returns the same body with `X-Idempotent-Replay: true` without transferring again.
6. Inspect account statements and `/api/v1/audit/ledger`.

| Operation | Endpoint |
| --- | --- |
| Create/list accounts | `POST / GET /api/v1/accounts` |
| Account details / statement | `GET /api/v1/accounts/{id}` / `GET /api/v1/accounts/{id}/statement` |
| Money movement | `POST /api/v1/deposits`, `/withdrawals`, `/transfers` |
| Reserve funds | `POST /api/v1/holds` |
| Settle / release reservation | `POST /api/v1/holds/{id}/capture`, `/void` |
| FX catalog / conversion | `GET /api/v1/exchange-rates`, `POST /api/v1/exchange-rates/convert` |
| Audit | `GET /api/v1/audit/ledger`, `/api/v1/audit/accounts/{id}` |
| Tenant metrics | `GET /api/v1/metrics` |

Amounts are integers in minor units: `1250` represents USD 12.50. The demo currencies use two decimal places. FX fee collection uses `fee_account_id`, an asset wallet in the source currency. This replaces the original `revenue_account_id` argument. Shared rate changes require the tenant setting `manage_exchange_rates=true`, assigned by an operator rather than tenant onboarding.

A standalone PowerShell API walkthrough is available in `test_all_apis.ps1` after starting and seeding the local application.

## Verification

```sh
php vendor/bin/pest --compact
php vendor/bin/pint --test
composer audit
```

The default suite uses in-memory SQLite. The PostgreSQL suite also launches independent PHP processes and deliberately holds locks to test contention:

```sh
php vendor/bin/pest -c phpunit.pgsql.xml --compact
```

Use a disposable PostgreSQL database named `quorum_test`, user `quorum_test`, at `127.0.0.1:55432`. Set `DB_PASSWORD` when needed. The tests recreate tables in that database. Windows XAMPP installations may need `php -d extension=php_pdo_pgsql.dll` instead of `php`.

The PostgreSQL scenarios cover competing spends, capture versus void, concurrent HTTP retries, and opposing transfers. The shared suite covers tenant boundaries, rollback of partial operations, expired reservations, fee conservation, decimal rounding, webhook timing, and signatures. CI runs both databases, Pint, and the dependency audit.

## Docker development stack

The Compose stack includes PHP-FPM, Nginx, PostgreSQL, Redis, a webhook worker, and a scheduler. Only the web port is published, on localhost.

1. Copy `.env.example` to `.env`.
2. Set `APP_KEY` to a Laravel key. If PHP/Composer are installed locally, use `php artisan key:generate`. Alternatively build the app, run `docker compose run --rm --no-deps app php artisan key:generate --show`, and copy the returned key into `.env`.
3. Set `LEDGER_DEMO_ENABLED=true` for the synthetic local dashboard.
4. Run:

```sh
docker compose build
docker compose up -d postgres redis
docker compose run --rm app php artisan migrate --seed --force
docker compose up -d
```

Open `http://localhost:8000`. Source files are baked into images; rebuild after changing code. Compose is a local development configuration, not a production deployment template.

## Project map

- `app/Domains/Ledger`: actions, DTOs, enums, models, auditing, fraud rules.
- `app/Http`: tenant authentication, ownership checks, idempotency, API controllers.
- `app/Jobs` and `app/Listeners`: webhook delivery after commit.
- `database`: schema and repeatable demo initialization.
- `tests/Concurrency`: PostgreSQL contention tests with independent processes.
- `docs/architecture.md`: design decisions, limits, and next steps.
