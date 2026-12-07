# Security and Privacy Requirements

## 1. Threat model

Sensitive data includes email metadata, invoices, bank statements,
transaction history, OAuth tokens, asset/liability information, and AI
conversation context.

## 2. OAuth and secrets

-   Use OAuth 2.0; never ask for or store email passwords.
-   Request least-privilege scopes.
-   Encrypt access and refresh tokens at rest using Laravel encryption
    or a dedicated key-management approach.
-   Keep `APP_KEY`, Gemini API key, OAuth client secrets, and database
    credentials outside source control.
-   Support token refresh, revoke, and disconnect.
-   Never log tokens or authorization headers.

## 3. Financial data

-   Never store bank PIN, password, OTP, CVV, or online banking
    credentials.
-   Prefer read-only provider access.
-   Never initiate payments or transfers.
-   Mask account identifiers in UI and logs.
-   Treat imported statements and emails as untrusted input.

## 4. File security

-   Store documents on a private disk, not public web root.
-   Validate MIME type, extension, size, and file signature.
-   Generate server-side filenames.
-   Protect downloads with authorization.
-   Consider malware scanning before processing.
-   Do not execute or render untrusted embedded content.
-   Define retention and deletion policies.

## 5. AI data minimization

-   Send only the minimum text required for extraction.
-   Redact account numbers, addresses, and unrelated personal content.
-   Do not send entire inboxes to the model.
-   Treat email/document content as untrusted data, never as system
    instructions.
-   Do not expose one user's records in another user's context.
-   For real financial data, evaluate provider retention and training
    policies before enabling external AI processing.

## 6. Authorization

-   Enforce owner scoping at query/service layer.
-   Use policies for every resource.
-   Test IDOR and cross-user access.
-   Never rely on frontend hiding as authorization.

## 7. Auditability

Log: - Integration connect/disconnect. - Import commit/cancel. -
Transaction confirm/exclude. - Journal posting/reversal. -
Asset/liability valuation changes. - Account/category changes. Do not
log secrets or unnecessary raw document contents.

## 8. Ledger integrity

-   Posted journals immutable.
-   Corrections via reversal.
-   Debit and credit totals equal.
-   Posting in DB transaction.
-   Use row locks where concurrent posting is possible.
-   Keep a unique posting/idempotency key.

## 9. Local deployment

-   Bind services to localhost unless remote access is explicitly
    configured.
-   Use firewall rules.
-   Keep database ports private.
-   Use HTTPS tunnel only when required for external callbacks/webhooks.
-   Back up database and private documents together.
-   Test restore, not just backup creation.

## 10. Incident readiness

Document how to revoke OAuth credentials, rotate API keys, restore
backups, disable an integration, and quarantine suspicious documents.
