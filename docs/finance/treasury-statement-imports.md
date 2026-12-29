# Step 8 — Treasury accounts and statement ingestion

## Scope

This increment introduces a private treasury bank-account registry and idempotent CSV statement ingestion. It does not connect to banks, initiate payments, reconcile balances, or post ledger adjustments.

## Bank-account registry

A treasury bank account maps to one active, non-control, single-currency asset ledger account with the same currency. Only a masked account reference is stored. Full account numbers, online banking credentials, card data, API keys and authentication secrets must never be entered into this registry.

## Canonical CSV format

Imports use a provider-neutral CSV with this exact header and column order:

transaction_date,value_date,reference,description,currency_code,amount

Dates use YYYY-MM-DD. Amount is a signed decimal string with up to eight fractional digits; positive values are inflows and negative values are outflows from the bank-account perspective. Currency must match the registered bank account. Transaction dates must fall within the declared statement period.

Each upload is limited to 10 MB and 5,000 transaction rows. Imports are all-or-nothing. The original file is stored on Laravel's private local disk, not the public web disk. A SHA-256 digest scoped to the bank account prevents the same file from being imported twice; retrying the same file with a different declared period is rejected. Imported statement lines retain their source row number and row hash. Imported statement metadata and lines are immutable through Eloquent guards and PostgreSQL triggers.

## Security and accounting boundary

Only authorized treasury users can register accounts or import statements. Imported rows are not automatically matched, posted, or treated as proof of cash availability. The next increment will add reconciliation workflows, independent review, exception handling and traceable matching against posted ledger lines. PostgreSQL 18 CI integration tests exercise direct-SQL mutation rejection for imported source records.

Before production, use private durable storage with backups, verify upload malware scanning and retention controls, and validate access policies. No live bank connection or real-money operation is enabled.
