# Step 7 — Finance control centre

## Scope

This increment provides configurable chart-of-accounts administration, non-overlapping accounting periods, controlled period close, journal submission and independent review, and a read-only finance overview.

No default chart of accounts, base currency, tax regime, accounting standard, or jurisdiction is assumed.

## Chart of accounts

Accounts are created with a unique code, name, accounting class, normal balance, optional parent, and either a fixed currency or multi-currency policy. Parent and child accounts must share an accounting class. Accounts with ledger activity are retained; deactivate rather than delete. Control accounts are reserved for later subledger integration.

## Accounting periods

Periods are date-bounded and may not overlap. A period cannot close while it contains draft journals or journals awaiting approval. Reopening is intentionally not exposed; any exceptional reopen workflow must require separate approval and a recorded reason.

## Journal maker-checker

A journal creator submits a complete draft for review. A different authorized reviewer records approve/reject and a rationale. The maker cannot approve their own journal. Posting remains a separate permission and is permitted only after approval. A rejected journal is marked void, retained for audit, and cannot be posted; create a corrected replacement draft.

## Database immutability

On PostgreSQL, migration 000006 installs database triggers that prevent updates/deletes to posted journal entries, prevent insert/update/delete of lines belonging to posted entries, and prevent audit-log updates/deletes. SQLite test runs skip PostgreSQL-only trigger DDL. The CI pipeline validates these triggers and the non-overlap constraint against PostgreSQL 18; the actual Supabase deployment still requires a separate migration/role/connection validation.

The trigger functions execute with the database role's normal privileges. Production must use a dedicated least-privilege application role and a separately controlled migration/owner role. Do not give application credentials ownership or superuser privileges. Validate trigger behavior against the actual Supabase PostgreSQL deployment before production.

## Reporting and production boundary

Dashboard counts and journal listings are derived from ledger records. Account balances and financial statements are not calculated here; those require approved reporting rules, opening balances, currency translation policy, and accounting review.

No deposits, withdrawals, investor balances, trades, payment rails, valuations, returns, fees, or real-money execution are introduced. Require jurisdiction-specific legal, regulatory, tax, accounting, and independent security review before live financial use.
