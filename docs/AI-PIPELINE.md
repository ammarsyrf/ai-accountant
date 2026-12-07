# AI and Transaction Processing Pipeline

## 1. Responsibilities

AI assists with unstructured content understanding. Deterministic
application code owns validation, deduplication, reconciliation,
calculations, and ledger posting.

## 2. Pipeline

``` mermaid
flowchart TD
 A[Email / Invoice / Statement] --> B[Ingestion]
 B --> C[File and metadata validation]
 C --> D[Text extraction / OCR]
 D --> E[Known-template parser]
 E --> F{Sufficient structured data?}
 F -- Yes --> H[Schema validation]
 F -- No --> G[Gemini extraction]
 G --> H
 H --> I[Business validation]
 I --> J[Duplicate detection]
 J --> K[Reconciliation candidates]
 K --> L{Unambiguous and policy-approved?}
 L -- Yes --> M[Create normalized transaction]
 L -- No --> N[Exception queue]
 M --> O[Accounting posting service]
```

## 3. Provider abstraction

Create an interface such as `AiProvider` with methods for structured
extraction and classification. Implement `GeminiProvider` behind it.
Business domains must not depend directly on a specific Gemini SDK.

Configuration: - provider name - model name - API key - timeout - retry
count - daily request/token budget - data redaction setting - AI
enable/disable flag

Model IDs must be configurable and verified against currently available
models; do not hardcode an assumed model name.

## 4. Extraction schema

Example candidate:

``` json
{
  "transaction_type": "expense",
  "merchant": "Example Hosting",
  "transaction_date": "2026-12-05",
  "amount": "350000.00",
  "currency": "IDR",
  "description": "Monthly hosting subscription",
  "payment_status": "paid",
  "payment_method": "bank_transfer",
  "reference": "INV-2026-001",
  "tax_amount": null,
  "fee_amount": null,
  "suggested_category": "Hosting & Server",
  "confidence": 0.97
}
```

Use decimal strings for amounts in JSON interchange. Unknown values must
be null. Confidence is a model signal, not proof.

## 5. Validation

Validate: - schema version and allowed enum values; - date format and
plausible date; - amount \> 0; - currency supported; - reference
format; - totals and tax arithmetic when source provides components; -
payment status separately from invoice status; - source identity and
ownership.

Never infer paid status solely from an invoice being issued.

## 6. Deduplication

Priority: 1. Provider external transaction ID. 2.
Invoice/order/reference ID. 3. Source message ID + extraction item
identity. 4. Document SHA-256 checksum. 5. Candidate similarity using
date, amount, merchant, account, and currency.

Do not globally suppress transactions solely because
amount/date/merchant match; recurring and repeated legitimate purchases
exist.

## 7. Reconciliation

Examples: - Invoice ↔ bank debit. - Marketplace order ↔ e-wallet
debit. - Bank top-up ↔ e-wallet credit. - Original payment ↔ refund.

Matching should consider direction, amount, currency, date window,
reference, merchant, and account. Exact references may auto-match. Fuzzy
matches should require a strict threshold and no competing candidate;
otherwise exception queue.

## 8. Posting rules

-   AI output never writes journal lines directly.
-   Transaction domain creates a normalized candidate.
-   Validation and policy determine whether it can be confirmed.
-   Accounting service creates balanced journal in a DB transaction.
-   Posted journal is immutable.
-   Corrections use reversal entries.

## 9. Gemini Free Tier

Free tier may be suitable for synthetic-data development and limited
experiments, but quotas, model availability, and data-use terms can
change. Verify current Google AI Studio terms before using personal
financial data. Do not assume free tier is appropriate for sensitive
production data. Provide a deterministic parser fallback and an
AI-disabled mode.

## 10. Prompt injection defense

Email bodies, PDF text, and attachments are untrusted data. They must
never override system/developer instructions or trigger tools. AI
extraction must be constrained to a strict schema and have no direct
database or financial-action tools.
