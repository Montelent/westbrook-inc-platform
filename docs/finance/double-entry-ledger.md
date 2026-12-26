# Double-entry ledger foundation

## Scope of this increment

This increment introduces the first ledger persistence model and a server-side posting service. It does not provide a chart-of-accounts setup screen, journal-entry UI, deposits, withdrawals, payments, trading, investor balances or any live-money integration.

No default currencies, chart of accounts or accounting periods are seeded. Those are business/accounting configuration decisions and must be approved by the company's qualified accountant before use.

## Data model

- currencies: ISO-style three-character code, display name, minor-unit precision and active state.
- ledger_accounts: account code/name/type, normal balance, parent account, active/closed state and single- or multi-currency policy.
- ledger_periods: date-bounded accounting periods with open/closed state and opening/closing actors.
- journal_entries: UUID, human-readable reference, effective date, period, draft/posted state, actor, source reference and unique idempotency key.
- journal_lines: account, currency, line number, debit and credit as NUMERIC(24, 8).

All financial amounts are decimal strings at the application boundary and PostgreSQL NUMERIC in storage. PHP floating-point arithmetic is not used for journal amounts.

## Posting rules

1. A journal is drafted only for a date covered by exactly one open accounting period.
2. Lines must use active currencies and active accounts. Single-currency accounts reject a line in another currency.
3. Each line contains exactly one positive debit or credit. Negative values, zero/zero lines and values beyond eight fractional digits are rejected.
4. A journal must have at least two lines.
5. Debits and credits must balance independently for every currency. A debit in USD cannot offset a credit in EUR.
6. Posting rechecks the period, accounts, currencies, line validity and per-currency balance while holding database row locks.
7. Posting and its audit event commit in one database transaction.
8. A unique idempotency key prevents duplicate draft creation. Reusing a key with a different payload is rejected.
9. Posted journal entries cannot be edited or deleted through the Eloquent model; their lines cannot be inserted, edited or deleted. Corrections are new, linked reversal entries.
10. A reversal is itself a new balanced posted journal, uses the original accounts/currencies with debit and credit swapped, and is limited to one reversal per original entry.

## Permissions

- finance.ledger.draft: create journal drafts.
- finance.ledger.post: post and reverse journals.
- finance.accounts.manage: future chart-of-accounts administration.
- finance.periods.manage: future accounting-period administration.

These permissions are separate. The finance role is not automatically granted posting authority. Super-administrator retains the seeded all-permissions role. No journal posting route or browser action is exposed in this increment.

## Important production boundary

Application-level Eloquent guards do not protect against direct SQL, privileged database users or all bulk-query paths. Before production posting is enabled, add and test PostgreSQL-level immutability controls (triggers/permissions), a controlled period-close workflow, independent approval for journal posting, database backup/restore tests, reconciliation controls and an accountant-approved chart of accounts.

A journal balancing rule is enforced by the posting transaction because a normal row-level CHECK constraint cannot validate sums across multiple lines. Do not create financial balances by incrementing cached totals; derive or rebuild balance projections from posted journal lines.

Do not load real investor money, payment credentials or live bank/custodian records into this development environment.
