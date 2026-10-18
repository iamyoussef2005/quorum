# Architecture and engineering decisions

## Transaction flow

```mermaid
flowchart LR
    A[API request] --> B[Authenticate tenant]
    B --> C[Check resource ownership]
    C --> D[Idempotency transaction]
    D --> E[Domain action]
    E --> F[Lock all participating accounts in ID order]
    F --> G[Validate and write balanced journals]
    G --> H[Balances and audit record]
    H --> I[Commit result and financial writes]
    I --> J[Dispatch webhook job]
```

Controllers validate tenant-scoped account references. Bound account and hold routes check ownership and return 404 across tenant boundaries. `CreateJournalAction` independently checks tenant membership, status, currency, and liquidity under row locks; console and direct domain calls cannot bypass the journal's tenant invariant.

## Money and account perspective

The journal engine supports debit-normal assets/expenses and credit-normal liabilities/equity/revenue. Wallet transfers, deposits, and withdrawals require compatible account directions to create a balanced journal. Arbitrary accounting operations can use explicit debit/credit entries.

The wallet demo models balances as assets. Escrow requires debit-normal accounts; FX explicitly uses distinct asset wallets. FX fees are collected into an asset fee wallet rather than presented as income recognition on a revenue account. This keeps the source amount conserved: gross debit = net clearing credit in wallet terms + fee wallet credit. In journal directions, the source is credited and the clearing/fee wallets are debited. Recognizing platform income in a general ledger would require a separate accounting model.

Amounts are integer minor units. Supported demonstration currencies have two decimal places. Exchange rates and fees remain decimal strings and are calculated with Brick Math, rounding half up only at the minor-unit boundary. Zero or negative results after conversion are rejected.

## Locking and concurrency

Every journal orders its `SELECT ... FOR UPDATE` by account ID. Capture locks the hold first, then the complete settlement account set. FX locks both currency legs and the fee wallet before writing either leg. This reduces circular-wait opportunities; it is not a claim that every future database interaction is deadlock-free.

The transfer fraud inspection runs after participating accounts are locked so competing transfers cannot both pass a stale velocity count. The rules are demonstration heuristics, not a compliance or fraud prevention product. All amounts use the same configured numeric threshold; no base-currency normalization is performed.

The PostgreSQL tests use separate PHP processes and distinct backend PIDs. A barrier starts both contenders and a deliberate pause after the first acquired lock makes lock overlap observable. SQLite tests alone cannot establish row-lock correctness.

## Idempotency

Keyed mutations acquire a tenant row lock and execute the request, financial writes, and completed response record in one transaction. A process crash before commit rolls back everything. Concurrent identical requests wait and replay the committed response. The key identifies the exact method, URI (including query), and raw body bytes; changing JSON formatting also changes request identity.

This deliberately serializes keyed writes per tenant. It is a correctness-first design suitable for this project, with a measurable throughput tradeoff. A future reservation/outbox design could support more parallelism but needs crash-safe ownership and recovery. Completed records are retained; `expires_at` is metadata, not an automatic permission to execute an old request again. Operators should not delete records blindly. Old persisted `processing` records from the original implementation require manual reconciliation before removal.

Monetary API mutations require a key. The local web playground also sends and requires idempotency keys on monetary mutations. It is disabled by default and unavailable in production. Quotes are read-only and do not reserve a key.

## Reservations

Creating the hold record and moving its money are atomic. Capture locks and rechecks current state, preventing two captures or capture plus void. Partial capture and remainder refund share one outer transaction. Expired reservations cannot be captured but can be released; the scheduler retries expiry release each minute. A failed release leaves the reservation active and is reported for intervention, for example when an account is frozen.

## Events and webhooks

Domain events run after the outermost commit. Laravel listener discovery is used once; a second manual registration would enqueue duplicate deliveries. Webhook signatures cover the exact bytes sent, redirects are disabled, and retries are bounded.

This is not an exactly-once delivery system. There is no durable transactional outbox: a process dying after ledger commit but before enqueue can lose a notification. Receivers should deduplicate deliveries by journal ID and event. Egress restrictions and endpoint verification are still needed before accepting untrusted webhook destinations in an internet-facing service; HTTPS validation alone does not prevent SSRF.

## Auditing and operational boundaries

Account audits compare cached balances to recorded entries. Global audits check debit/credit totals per journal using PostgreSQL-compatible SQL. Application code writes entries and audit rows, but database roles/triggers do not yet enforce append-only access. An operator with direct database access can mutate history; this project does not claim tamper-proof storage.

Tenant metrics require authentication and aggregate volume by currency rather than summing unrelated units. Demo seeding is transactional and skips an existing ledger rather than resetting cached balances underneath recorded entries. The demo does not configure an outgoing webhook.

## Session-owned demo workspaces

The web playground provisions a synthetic tenant per browser session, with a server-side session pointer and a SHA-256 session ownership marker. A supplied tenant ID alone cannot claim another workspace. All playground requests take the tenant lock, so a reset cannot race a capture or read an intermediate state. Reset requires explicit confirmation and deletes/reinitializes only that owned synthetic tenant's accounts, journals, holds, and related records in one transaction. Shared exchange rates and seeded API tenants are preserved.

The demo does not publish balance broadcasts or enqueue outgoing webhook jobs. Its dashboard reads the real ledger through HTTP JSON results. It needs no external frontend assets. The session store and local demo environment gate remain required, even though the demo has no login screen.

## Next portfolio milestones

1. Add an authenticated dashboard for API tenants and a separately hosted public demonstration with rate limits, retention, and expiry cleanup.
2. Extend the existing journal inspector, account statements, and guided walkthrough with a reservation timeline and webhook history.
3. Add a durable outbox and receiver-side delivery deduplication examples.
4. Introduce stricter database constraints, append-only roles, and an account ownership policy for ordinary users within a tenant.
5. Measure PostgreSQL contention and request latency with a reproducible workload; publish results with hardware and configuration.

The repository changes are a schema baseline for fresh development databases. The audit polymorphic identifier was corrected to UUID; existing populated installations need an explicit data migration and the old idempotency payload format needs reconciliation before upgrading. No deployed database was modified by this work.
