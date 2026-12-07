# API Specification --- v1

Base path: `/api/v1`. The Inertia web application may use session
authentication; API endpoints must use the configured auth middleware,
CSRF protection where applicable, and owner-scoped authorization. Never
trust client-supplied `user_id`.

## Response conventions

Success:

``` json
{"success":true,"data":{},"meta":{}}
```

Error:

``` json
{"success":false,"message":"Validation failed","errors":{}}
```

Use pagination for collection endpoints. Return 202 for accepted
background jobs. Never return OAuth tokens, raw credentials, or
unnecessary raw email content.

## Authentication

  Method   Endpoint         Purpose
  -------- ---------------- --------------
  GET      `/auth/user`     Current user
  POST     `/auth/logout`   Logout

## Integrations

  Method   Endpoint                                    Purpose
  -------- ------------------------------------------- -------------------
  GET      `/integrations`                             List connections
  GET      `/integrations/{id}`                        Connection detail
  GET      `/integrations/{provider}/connect`          Begin OAuth
  GET      `/integrations/oauth/{provider}/callback`   OAuth callback
  POST     `/integrations/{id}/sync`                   Queue sync
  GET      `/integrations/{id}/sync-runs`              Sync history
  POST     `/integrations/{id}/disconnect`             Disconnect/revoke

Provider values: `gmail`, `outlook`. Provider callbacks must validate
state, nonce where applicable, redirect URI, and requested scopes.

## Documents and imports

  Method   Endpoint                      Purpose
  -------- ----------------------------- -----------------------------
  GET      `/documents`                  List documents
  POST     `/documents`                  Upload document
  GET      `/documents/{id}`             Document detail
  GET      `/documents/{id}/download`    Authorized private download
  POST     `/documents/{id}/reprocess`   Queue reprocessing
  POST     `/imports`                    Create import batch
  POST     `/imports/{id}/upload`        Upload statement
  POST     `/imports/{id}/preview`       Parse preview
  PUT      `/imports/{id}/mapping`       Save column mapping
  POST     `/imports/{id}/validate`      Validate rows
  POST     `/imports/{id}/commit`        Commit valid rows
  POST     `/imports/{id}/cancel`        Cancel uncommitted batch

## Transactions

  Method   Endpoint                       Purpose
  -------- ------------------------------ ---------------------------------
  GET      `/transactions`                Paginated list and filters
  POST     `/transactions`                Manual transaction
  GET      `/transactions/{id}`           Detail with sources
  PATCH    `/transactions/{id}`           Update eligible unposted record
  POST     `/transactions/{id}/confirm`   Confirm candidate
  POST     `/transactions/{id}/post`      Post to ledger
  POST     `/transactions/{id}/reverse`   Create reversal
  POST     `/transactions/{id}/exclude`   Exclude from books

## Accounting

  Method   Endpoint                            Purpose
  -------- ----------------------------------- ---------------------------
  GET      `/accounting/chart-of-accounts`     Accounts
  GET      `/accounting/journals`              Journal list
  GET      `/accounting/journals/{id}`         Journal detail
  GET      `/accounting/periods`               Periods
  POST     `/accounting/periods/{id}/close`    Close period
  POST     `/accounting/periods/{id}/reopen`   Reopen with authorization

## Wealth

  Method   Endpoint                               Purpose
  -------- -------------------------------------- --------------------------------
  GET      `/wealth/overview`                     Assets, liabilities, net worth
  GET      `/wealth/assets`                       List assets
  POST     `/wealth/assets`                       Create asset
  PATCH    `/wealth/assets/{id}`                  Update asset
  POST     `/wealth/assets/{id}/valuations`       Add valuation
  GET      `/wealth/liabilities`                  List liabilities
  POST     `/wealth/liabilities`                  Create liability
  POST     `/wealth/liabilities/{id}/snapshots`   Add balance snapshot
  GET      `/wealth/net-worth/history`            Net worth history

## Reconciliation

  Method   Endpoint                        Purpose
  -------- ------------------------------- -------------------
  GET      `/reconciliation`               Candidate matches
  GET      `/reconciliation/{id}`          Match detail
  POST     `/reconciliation/{id}/match`    Confirm match
  POST     `/reconciliation/{id}/reject`   Reject candidate
  POST     `/reconciliation/run`           Queue matching

## Reports and planning

  Method   Endpoint                      Purpose
  -------- ----------------------------- -------------------
  GET      `/reports/dashboard`          Dashboard
  GET      `/reports/income-statement`   Income/expense
  GET      `/reports/balance-sheet`      Balance sheet
  GET      `/reports/cash-flow`          Cash flow
  GET      `/reports/net-worth`          Net worth
  GET      `/reports/expenses`           Expense analytics
  GET      `/budgets`                    List budgets
  POST     `/budgets`                    Create budget
  PATCH    `/budgets/{id}`               Update budget
  GET      `/financial-goals`            List goals
  POST     `/financial-goals`            Create goal

## AI assistant

  Method   Endpoint                            Purpose
  -------- ----------------------------------- ---------------------
  GET      `/ai/conversations`                 List conversations
  POST     `/ai/conversations`                 Create conversation
  GET      `/ai/conversations/{id}`            Conversation detail
  POST     `/ai/conversations/{id}/messages`   Ask question
  GET      `/ai/usage`                         Usage metrics

## API implementation rules

-   Validate every request with Form Requests.
-   Use Policies for resource ownership.
-   Use API Resources/DTOs for stable response shapes.
-   Queue long-running provider, OCR, and AI work.
-   Use idempotency keys for commit/post operations.
-   Log correlation IDs, not secrets.
-   Do not expose provider tokens or private document paths.
