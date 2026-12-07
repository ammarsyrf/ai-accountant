# Architecture --- AI Accountant

## 1. Architectural decision

Use a **Laravel modular monolith** for V1. Avoid microservices until
there is a measured scaling or isolation requirement.

## 2. Stack

-   Laravel (select a currently supported version compatible with
    installed PHP)
-   React + Inertia.js + TypeScript
-   MySQL 8+
-   Laravel Queue: database driver initially
-   Redis + Horizon: optional next step, preferably Docker/WSL2 on
    Windows
-   Gemini API behind an `AiProvider` interface
-   Gmail API and Microsoft Graph
-   Private local filesystem storage
-   Vite and Tailwind CSS

## 3. Logical architecture

``` mermaid
flowchart TD
  A[Gmail accounts] --> C[Connector adapters]
  B[Outlook accounts] --> C
  D[Bank/e-wallet statements] --> E[Import adapters]
  F[Marketplace emails/invoices] --> C
  C --> G[Ingestion and idempotency]
  E --> G
  G --> H[Private document storage]
  G --> I[Extraction pipeline]
  H --> I
  I --> J[AI provider + deterministic parsers]
  J --> K[Validation and normalization]
  K --> L[Duplicate detection]
  L --> M[Reconciliation]
  M --> N[Transaction domain]
  N --> O[Double-entry accounting]
  O --> P[Reports and wealth calculations]
  P --> Q[React/Inertia UI and read-only AI assistant]
```

## 4. Domain boundaries

-   Identity: users, auth, authorization.
-   Integrations: provider OAuth, tokens, connector adapters, sync
    cursors.
-   Ingestion: source events, message metadata, idempotency.
-   Documents: private files, OCR, extraction artifacts.
-   Imports: CSV/PDF statement import batches and row mapping.
-   AI: provider abstraction, schema extraction, classification, usage
    tracking.
-   Transactions: normalized transactions, merchants, categories, source
    links.
-   Accounting: chart of accounts, journal posting, reversal, periods.
-   Reconciliation: matching candidates and confirmed matches.
-   Wealth: assets, liabilities, valuation snapshots, net worth.
-   Planning: budgets and goals.
-   Reports: ledger-backed query services.
-   Assistant: read-only tools over approved query services.

## 5. Data flow

1.  Connector receives metadata/event.
2.  Ingestion stores source identity and idempotency key.
3.  Relevant email/document is stored privately.
4.  Extraction job parses text/OCR.
5.  AI returns structured candidate data.
6.  Validator checks required fields, dates, amount, currency, and
    consistency.
7.  Duplicate detector checks provider IDs, references, hashes, and
    fuzzy candidates.
8.  Reconciliation links multiple evidence sources to one transaction.
9.  Transaction service creates/updates eligible normalized record.
10. Accounting service posts balanced journal atomically.
11. Reports query ledger and valuation snapshots.

## 6. Localhost constraints

-   Gmail/Outlook OAuth callback URLs must exactly match provider
    configuration.
-   External webhooks require a reachable HTTPS endpoint; polling is the
    reliable local MVP.
-   Gmail push/Pub/Sub and Microsoft Graph subscriptions can be later
    enhancements.
-   Database queue is sufficient for initial local development.
-   Redis/Horizon can be added after the job contracts and retry
    behavior are tested.

## 7. Reliability

-   Each ingestion job has a stable idempotency key.
-   External calls happen in jobs, not HTTP request lifecycle.
-   Retry transient errors with exponential backoff and jitter.
-   Permanent errors are recorded and surfaced.
-   A failed connector must not stop other connectors.
-   Ledger posting uses DB transactions and row locks where required.

## 8. Reporting source of truth

-   Cash/account balances: posted journal lines, optionally cached.
-   Income/expenses: posted ledger accounts.
-   Net worth: assets minus liabilities using dated valuation snapshots
    and account balances.
-   AI-generated explanations are not authoritative financial
    calculations.
