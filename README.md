# 🏦 ApexLedger &mdash; Enterprise Fintech Double-Entry Ledger & Digital Wallet Platform

[![Tests](https://img.shields.io/badge/Pest%20Tests-21%20Passed%20(87%20Assertions)-brightgreen?style=for-the-badge&logo=pest)](https://pestphp.com)
[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php)](https://php.net)
[![OpenAPI](https://img.shields.io/badge/OpenAPI%203.0-Scramble%20Live-6BA539?style=for-the-badge&logo=openapiinitiative)](http://localhost:8000/docs/api)
[![Docker](https://img.shields.io/badge/Docker-Microservices%20Ready-2496ED?style=for-the-badge&logo=docker)](docker-compose.yml)
[![License](https://img.shields.io/badge/License-MIT-green?style=for-the-badge)]()

> **ApexLedger** is an institutional-grade, multi-currency financial ledger and digital wallet platform designed for high-concurrency environments. Built on **Laravel 12** and **PHP 8.2**, it enforces strict double-entry bookkeeping (`Sum(Debits) == Sum(Credits)`), provides a two-phase escrow & pre-authorization mechanism, executes cross-border FX conversions, blocks suspicious transfers via real-time fraud heuristics, and serves interactive OpenAPI 3.0 documentation.

---

## 🌟 Why this project stands out to Tech Leads & Recruiters

Recruiters and Senior Engineers see thousands of basic CRUD apps. ApexLedger demonstrates mastery over the most challenging problems in financial engineering:

1. **Zero Balance Tampering (Double-Entry Invariant)**: Balances are never modified directly. Every movement of funds is an immutable pair of debit and credit ledger entries.
2. **Two-Phase Commit Escrow & Holds**: Pre-authorize funds (`Hold`), settle upon delivery (`Capture`), or refund (`Void`) with automatic remainder restitution (identical to Stripe and Uber).
3. **Multi-Currency FX Engine**: Instant cross-border transfers (e.g. USD to EUR) using dual balanced journals and automatic platform fee splits.
4. **Real-Time Fraud & Anomaly Shield**: Intercepts velocity spikes (>5 transfers/min), self-transfers, and high-value anomalies before database writes.
5. **Deterministic Lock Ordering**: Mathematically prevents circular wait database deadlocks during concurrent bi-directional payments.
6. **Network Reliability with Idempotency**: Atomic reservation, cryptographic payload hashing, and cached replay protection (`X-Idempotent-Replay: true`).
7. **Interactive OpenAPI / Swagger Documentation**: Full interactive API sandbox available out-of-the-box at `/docs/api`.

---

## 📐 System Architecture

```mermaid
flowchart TD
    Client["Client / Third-Party Fintech App"] -->|HTTPS + X-Idempotency-Key| ApiGateway["API Gateway (Laravel 12)"]

    subgraph SecurityLayer ["Security, Auth & Fraud Layer"]
        ApiGateway --> Auth["Tenant Authentication (SHA-256 API Key)"]
        Auth --> IdemCheck{"Idempotency Record Exists?"}
        IdemCheck -->|Completed & Hash Matches| CachedResponse["⚡ Return 200 (X-Idempotent-Replay: true)"]
        IdemCheck -->|Payload Tampered| ConflictError["❌ Return 422 Validation Conflict"]
        IdemCheck -->|New Request| FraudShield["🛡️ Real-Time Fraud & Velocity Rules Engine"]
        FraudShield -->|Velocity Spike / AML Breach| SecurityAlert["🚨 403 Forbidden Security Alert"]
    end

    FraudShield --> Router{"Transaction Type"}

    subgraph EngineScope ["Institutional Double-Entry Engine"]
        Router -->|P2P Transfer| P2PAction["TransferFundsAction"]
        Router -->|Pre-Auth / Escrow| HoldAction["CreateHoldAction / CaptureHoldAction"]
        Router -->|Multi-Currency| FXAction["ExchangeCurrencyAction (Dual Journals)"]

        P2PAction & HoldAction & FXAction --> ACIDTx["Database Transaction (ACID Isolation)"]
        ACIDTx --> LockAsc["Deterministic Lock: sort(account_ids) -> lockForUpdate()"]
        LockAsc --> ValidateRules["Check Overdraft & Liquidity Limits"]
        ValidateRules --> WriteJournals["Commit Journal & Balanced Ledger Entries (Debit == Credit)"]
        WriteJournals --> WriteAudit["Record Immutable Audit Trail"]
    end

    ACIDTx --> DomainEvents["Dispatch Domain Events"]
    DomainEvents --> Queue["Redis Queue / Laravel Horizon"]
    Queue --> WebhookJob["Dispatch Outgoing Webhook (HMAC-SHA256 Signature)"]
```

---

## 🚀 Key Engineering Features

### 1. Two-Phase Escrow & Pre-Authorizations (Holds)
Supports pre-authorizing customer funds before a service is completed:
- `POST /api/v1/holds`: Freezes customer funds and moves them to an Escrow holding vault.
- `POST /api/v1/holds/{id}/capture`: Settles the payment to the merchant. If the merchant captures less than the held amount, the remainder is **automatically refunded** to the customer's available balance!
- `POST /api/v1/holds/{id}/void`: Releases the entire hold and returns funds immediately.

### 2. Multi-Currency FX Engine
Performs real-time currency conversions between USD, EUR, SAR, GBP:
- Manages dynamic exchange rates with configurable spread fees (`GET /api/v1/exchange-rates`).
- Employs a dual-journal architecture ensuring zero balance drift across currency boundaries.

### 3. Real-Time Fraud & Anomaly Shield
Evaluates transfers against heuristic rules:
- **Velocity Rule**: Flags accounts attempting more than 5 transfers within 60 seconds.
- **Threshold Rule**: High-value transactions exceeding $500,000.00 require secondary compliance approval.
- **Circular Flow Rule**: Disallows transfers where source and destination accounts are identical.

### 4. Interactive OpenAPI 3.0 Documentation (Swagger)
ApexLedger automatically exposes an interactive API documentation portal powered by **Dedoc Scramble** at `/docs/api`. Developers and recruiters can explore schemas and test endpoints directly from the browser.

---

## 🧪 Automated Test Suite (21 Tests, 87 Assertions &bull; 100% Pass)

Execute the full suite:
```bash
php vendor/bin/pest
```

```text
   PASS  Tests\Unit\ExampleTest
   PASS  Tests\Feature\Api\LedgerApiTest
   PASS  Tests\Feature\ExampleTest
   PASS  Tests\Feature\Ledger\DeadlockPreventionAndLockOrderingTest
   PASS  Tests\Feature\Ledger\DoubleEntryIntegrityTest
   PASS  Tests\Feature\Ledger\EscrowHoldAndReleaseTest
   PASS  Tests\Feature\Ledger\FraudDetectionRulesTest
   PASS  Tests\Feature\Ledger\HighConcurrencyTransferSimulationTest
   PASS  Tests\Feature\Ledger\IdempotencyMiddlewareTest
   PASS  Tests\Feature\Ledger\MultiCurrencyExchangeTest
   PASS  Tests\Feature\Ledger\OverdraftAndLiquidityTest

Tests:    21 passed (87 assertions)
Duration: 2.12s
```

---

## ⚡ Quick Start & Docker Deployment

### Local Development
```bash
# 1. Clone the repository
git clone https://github.com/your-username/apex-ledger.git
cd apex-ledger

# 2. Install dependencies
composer install

# 3. Setup environment and migrations
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed

# 4. Start the local server
php artisan serve
```

### Docker Microservices Stack
```bash
docker-compose up -d --build
```
This provisions:
- **PHP 8.2-FPM** Application Container
- **PostgreSQL 16** Database
- **Redis 7** Queue & Cache
- **Nginx** Reverse Proxy

---

## 📖 Live Endpoints Quick Reference

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/docs/api` | **Interactive OpenAPI / Swagger Documentation** |
| `GET` | `/api/v1/metrics` | **Prometheus & Observability Metrics** |
| `POST` | `/api/v1/tenants` | Onboard new tenant & issue API Key |
| `GET/POST` | `/api/v1/accounts` | List or create institutional & wallet accounts |
| `POST` | `/api/v1/transfers` | Execute double-entry idempotent transfer |
| `POST` | `/api/v1/deposits` | Deposit funds from clearing accounts |
| `POST` | `/api/v1/withdrawals` | Withdraw funds to clearing accounts |
| `POST` | `/api/v1/holds` | Pre-authorize funds in Escrow |
| `POST` | `/api/v1/holds/{id}/capture` | Capture hold & disburse to merchant |
| `POST` | `/api/v1/holds/{id}/void` | Void hold & refund customer |
| `GET/POST` | `/api/v1/exchange-rates` | Manage FX pairs & convert cross-currency |
| `GET` | `/api/v1/audit/ledger` | Run global mathematical ledger invariant audit |

---

## 💼 LinkedIn Post Template (Copy & Share)

```text
🚀 Elevating Backend Engineering: How I built an Enterprise Double-Entry Ledger, Escrow & FX Engine in Laravel 12.

Handling financial transactions in distributed systems is notoriously difficult. A simple network drop or simultaneous concurrent request can cause double-spending, circular wait deadlocks, or accounting balance drift.

To showcase institutional banking architecture, I built ApexLedger:

🔥 Key Highlights:
1️⃣ Two-Phase Commit Escrow (Holds):
Implemented Pre-Authorization, Capture, and Void mechanics (similar to Stripe & Uber). If a merchant partially captures a held amount, the remainder is automatically returned to the customer's available balance.

2️⃣ Deterministic Lock Ordering:
Solved the circular wait deadlock problem by sorting participating account UUIDs in ascending order before acquiring `lockForUpdate()`.

3️⃣ Multi-Currency FX Engine:
Real-time currency exchange (USD, EUR, SAR, GBP) with dual balanced double-entry journals ensuring zero currency drift.

4️⃣ Real-Time Fraud & Anomaly Shield:
Heuristic rule engine blocking rapid velocity spikes (>5 tx/min), self-transfers, and unverified large amounts with instant 403 Security Alerts.

5️⃣ Zero-Config OpenAPI 3.0 Documentation:
Self-generating interactive API documentation powered by Dedoc Scramble accessible at `/docs/api`.

🛠️ Tech Stack: Laravel 12, PHP 8.2 (Strict Types), Pest PHP (21 tests, 87 assertions), PostgreSQL, Redis, Docker, Chart.js.

Check out the repository, architecture diagrams, and test suite:
👉 [Link to GitHub Repository]

#Laravel #PHP #Fintech #SystemDesign #SoftwareEngineering #CleanCode #Banking #Docker #WebDevelopment
```

---

## 📜 License
This project is open-source under the [MIT License](LICENSE).
