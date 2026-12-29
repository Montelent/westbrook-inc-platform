# Double-entry ledger foundation

## Scope

Step 6 introduced the ledger persistence model and journal drafting/posting service. Step 7 adds the finance administration and independent maker-checker controls around it.

The platform currently has no default currencies, chart of accounts, accounting periods or opening balances. Those are business/accounting configuration decisions and must be approved by qualified finance professionals before use.

## Data model

- currencies: three-character code, display name, minor-unit precision and active state.
- ledger_accounts: account code/name/type, normal balance, parent account, active/inactive state, control-account flag and single- or multi-currency policy.
- ledger_periods: date-bounded accounting periods with open/closed state and opening/closing actors.
- journal_entries: UUID, human-readable reference, effective date, period, draft/posted/void state, approval state, maker/reviewer/poster, source reference and unique idempotency key.
- journal_lines: account, currency, line number, debit and credit as NUMERIC(24, 8).

All financial amounts are decimal strings at the application boundary and PostgreSQL NUMERIC in storage. PHP floating-point arithmetic is not used for journal amounts.

## Draft and posting rules

1. A journal is drafted only for a date covered by exactly one open accounting period.
2. Lines must use active currencies and active non-control accounts. Single-currency accounts reject a line in another currency.
3. Each line contains exactly one positive debit or credit. Negative values, zero/zero lines and values beyond eight fractional digits are rejected.
4. A journal must have at least two lines.
5. Debits and credits must balance independently for every currency. A debit in USD cannot offset a credit in EUR.
6. Posting rechecks the period, accounts, currencies, line validity and per-currency balance while holding database row locks.
7. Posting and its audit event commit in one database transaction.
8. A unique idempotency key prevents duplicate draft creation. Reusing a key with a different payload is rejected.
9. A journal must be submitted and approved by a user other than its maker before posting. Posting is a separate permission.
10. Rejected journals are marked void and retained for audit. A corrected journal must be created as a new draft.
11. Posted journal entries and their lines cannot be modified or deleted. PostgreSQL triggers enforce this at the database layer, not only through Eloquent guards.
12. The PostgreSQL trigger also rejects a transition to posted unless an independent approver is recorded.
13. A PostgreSQL exclusion constraint prevents overlapping accounting periods. Period creation additionally uses a transaction advisory lock and application validation.

## Permissions

- finance.ledger.draft: create and submit journal drafts.
- finance.ledger.review: approve or reject journals independently of the maker.
- finance.ledger.post: post approved journals; not automatically granted to the finance role.
- finance.accounts.manage: create accounts and activate/deactivate them.
- finance.periods.manage: create and close accounting periods.

The finance role can draft/review and administer accounts/periods under the seeded permissions, but it is not automatically granted posting authority. Super-administrator retains the seeded all-permissions role. The journal reversal method is temporarily disabled until a dedicated independent reversal-approval workflow is implemented.

## Database integrity and validation

Migration 000006 adds PostgreSQL triggers that prevent update/delete of posted journal headers, insert/update/delete of lines belonging to posted journals, and update/delete of audit records. It also validates the approval condition when a journal is posted.

The PostgreSQL 18 CI job runs integration tests for overlapping-period rejection and posted-journal/line immutability. The standard PHP 8.3/8.6 jobs run the rest of the test suite using SQLite; PostgreSQL-only tests are skipped there.

The PostgreSQL CI tests do not replace deployment validation against Supabase. Before production, verify the actual provider's PostgreSQL version, migration privileges, trigger behavior, connection pooler behavior and least-privilege application role. Use a separate controlled migration/owner role; application credentials must not own tables or have superuser privileges.

## Reporting and production boundary

The finance dashboard counts accounts, periods, pending approvals and posted journals. It does not calculate account balances or financial statements. Those require approved opening balances, accounting policy, currency translation, valuation and reporting methodology.

No deposits, withdrawals, payment processing, investor balances, trades, KYC, treasury, valuations, returns, fees or real-money execution are introduced. Require jurisdiction-specific legal, regulatory, tax, accounting and independent security review before live financial use.
