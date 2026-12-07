# Development Roadmap

Milestones are sequential. Each milestone requires tests, documentation
update, and explicit acceptance before the next begins.

  -----------------------------------------------------------------------
  Milestone               Scope                   Deliverable
  ----------------------- ----------------------- -----------------------
  M0                      Environment inspection, Verified foundation
                          repo setup, docs,       
                          dependencies            

  M1                      Authentication,         Secure identity
                          policies, secrets,      
                          audit                   

  M2                      Chart of accounts,      Accounting core
                          periods, journals,      
                          reversal                

  M3                      Financial accounts,     Transaction core
                          categories,             
                          transactions            

  M4                      Assets, liabilities,    Wealth core
                          valuation, net worth    

  M5                      Gmail/Outlook OAuth and Integrations
                          connector contracts     

  M6                      Email sync, filters,    Email ingestion
                          cursor, idempotency,    
                          queue                   

  M7                      Private documents,      Document pipeline
                          PDF/OCR/CSV extraction  

  M8                      Gemini adapter, schema  AI engine
                          extraction, validation  

  M9                      Deduplication and       Matching engine
                          reconciliation          

  M10                     Historical CSV import,  History migration
                          mapping, opening        
                          balances                

  M11                     Dashboard, income       Reports
                          statement, balance      
                          sheet, cash flow        

  M12                     Budgets and financial   Planning
                          goals                   

  M13                     Read-only AI assistant  Financial assistant
                          with grounded answers   

  M14                     Security, performance,  V1 release candidate
                          backup/restore,         
                          regression              
  -----------------------------------------------------------------------

## M0 acceptance

-   Environment report exists.
-   PHP/Composer/Node/MySQL versions verified.
-   Existing repository inspected before modification.
-   Dependency plan approved.
-   MySQL connection plan documented.
-   Domain structure plan documented.
-   No M1+ implementation started.

## M1 acceptance

-   Auth works.
-   Cross-owner access tests pass.
-   Sensitive credentials encrypted.
-   Audit foundation exists.

## M2 acceptance

-   Posted journals balance.
-   Invalid journals rejected.
-   Posted journals immutable.
-   Reversal works.
-   Unit tests cover edge cases.

## M3 acceptance

-   Income, expense, transfer, refund work.
-   Source traceability works.
-   Transfers excluded from income/expense totals.

## M4 acceptance

-   Assets and liabilities tracked.
-   Valuation history works.
-   Net worth equals assets minus liabilities.
-   Bank/e-wallet balances are not double-counted.

## M5-M6 acceptance

-   Multiple accounts connect independently.
-   OAuth state validation and token refresh work.
-   Sync resumes from cursor.
-   Repeated sync is idempotent.
-   Connector failures isolated.

## M7-M8 acceptance

-   Private documents processed.
-   Extraction schema validated.
-   AI failures and quota limits recover safely.
-   AI can be disabled.

## M9-M10 acceptance

-   Duplicate evidence is not posted twice.
-   Ambiguous matches are held.
-   CSV import supports preview, validation, errors, and idempotent
    commit.
-   Opening balance is not double-counted.

## M11-M13 acceptance

-   Reports reconcile to ledger.
-   Historical reports are reproducible.
-   AI answers use read-only financial queries and cite underlying
    records.

## M14 acceptance

-   Full critical regression suite passes.
-   Backup and restore tested.
-   No unbalanced posted journals.
-   No duplicate postings under retries.
-   Security review completed.
-   Known limitations documented.

## Schedule guidance

An 8--12 week estimate is a planning target, not a guarantee.
Bank/e-wallet API availability, OAuth verification, document formats,
and local environment can extend the schedule.
