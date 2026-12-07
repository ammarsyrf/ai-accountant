# Entity Relationship Design --- AI Accountant

## 1. ERD

``` mermaid
erDiagram
  USERS ||--o{ CONNECTED_ACCOUNTS : owns
  USERS ||--o{ FINANCIAL_ACCOUNTS : owns
  USERS ||--o{ TRANSACTIONS : owns
  USERS ||--o{ CHART_OF_ACCOUNTS : owns
  USERS ||--o{ ASSETS : owns
  USERS ||--o{ LIABILITIES : owns
  USERS ||--o{ IMPORT_BATCHES : owns

  CONNECTED_ACCOUNTS ||--o{ SYNC_RUNS : runs
  CONNECTED_ACCOUNTS ||--o{ SOURCE_MESSAGES : receives
  SOURCE_MESSAGES ||--o{ DOCUMENTS : attaches
  SOURCE_MESSAGES ||--o{ INGESTION_EVENTS : creates

  DOCUMENTS ||--o{ EXTRACTION_RESULTS : processed
  EXTRACTION_RESULTS ||--o{ EXTRACTION_ITEMS : yields

  IMPORT_BATCHES ||--o{ IMPORT_ROWS : contains

  TRANSACTIONS ||--o{ TRANSACTION_SOURCES : evidenced_by
  TRANSACTIONS }o--o| CATEGORIES : categorized
  TRANSACTIONS }o--o| FINANCIAL_ACCOUNTS : affects
  TRANSACTIONS ||--o{ JOURNAL_ENTRIES : posts

  CHART_OF_ACCOUNTS ||--o{ JOURNAL_LINES : account
  JOURNAL_ENTRIES ||--|{ JOURNAL_LINES : contains

  TRANSACTIONS ||--o{ RECONCILIATION_MATCHES : matched
  ASSETS ||--o{ ASSET_VALUATIONS : valued
  LIABILITIES ||--o{ LIABILITY_SNAPSHOTS : tracked

  USERS ||--o{ BUDGETS : owns
  USERS ||--o{ FINANCIAL_GOALS : owns
  USERS ||--o{ AI_CONVERSATIONS : owns
  AI_CONVERSATIONS ||--o{ AI_MESSAGES : contains
```

## 2. Core entities and relationships

### Identity and integrations

-   `users`: owner of all personal records.
-   `connected_accounts`: one row per connected provider identity;
    supports many Gmail/Outlook accounts.
-   `sync_runs`: each synchronization attempt and result.
-   `sync_cursors`: provider-specific continuation state.
-   `source_messages`: provider message metadata and external message
    ID.
-   `ingestion_events`: immutable ingestion event identity and
    processing status.

### Documents and extraction

-   `documents`: private file metadata, checksum, MIME type, size,
    storage disk/path.
-   `extraction_results`: parser/AI result, schema version,
    provider/model, confidence and validation status.
-   `extraction_items`: one candidate transaction or line item extracted
    from a document.

### Finance

-   `financial_accounts`: bank, cash, e-wallet, card, savings,
    investment accounts.
-   `categories`: income/expense category tree.
-   `merchants`: normalized merchant identity.
-   `transactions`: normalized financial event.
-   `transaction_sources`: many-to-many evidence links between
    transaction and source message/document/import row.

### Accounting

-   `chart_of_accounts`: ledger account tree and account type.
-   `journal_entries`: journal header and posting state.
-   `journal_lines`: debit/credit lines.
-   `accounting_periods`: open/closed periods.
-   `reconciliation_matches`: candidate and confirmed matching
    relationships.

### Wealth

-   `assets`: non-duplicated asset records such as property, vehicle,
    electronics, investment holdings.
-   `asset_valuations`: dated valuation history.
-   `liabilities`: loans, credit card debt, payables.
-   `liability_snapshots`: dated outstanding balance history.

### Planning and AI

-   `budgets`, `financial_goals`.
-   `ai_conversations`, `ai_messages`.
-   `notifications`, `audit_logs`.

## 3. Important modeling decisions

-   `transactions.amount` is positive; `transaction_type` defines
    direction.
-   Transfer is one economic movement represented by linked
    source/destination legs or one transfer aggregate with balanced
    ledger entries. It must not affect income/expense totals.
-   `transaction_sources` supports multiple evidence records for one
    transaction.
-   Email/order/invoice records are not automatically cash transactions.
-   Posted journal entries are immutable.
-   Bank/e-wallet accounts are assets represented in the chart of
    accounts; do not duplicate them as separate manually valued assets
    in net worth.
-   Non-cash assets require valuation history.
-   Store currency on monetary records even though IDR is the initial
    base currency.
