# PostgreSQL Data and Database Conventions

## Core principles
PostgreSQL is the authoritative store for application and financial state. Design relationally first; introduce JSONB only for genuinely variable provider payloads, metadata or versioned configuration—not as a substitute for well-defined business tables.

## Naming and identifiers
- Use plural snake_case table names consistently.
- Use UUID primary keys (UUIDv7 where supported by the selected stack) for externally exposed/domain records. Internal high-volume tables may use bigint only when justified and never expose sequential identifiers as authorization.
- Use explicit foreign keys, unique constraints, check constraints and delete behavior.
- Prefer soft deletion only for recoverable master data. Never soft-delete or hard-delete posted financial records, audit events or required evidence.
- Use created_at and updated_at where lifecycle semantics apply. Use UTC timestamps (timestamptz) for instants.

## Monetary and currency data
- Use NUMERIC(24, 8) as a starting precision for monetary/quantity calculations, then set domain-specific precision and scale based on instrument and currency requirements.
- Never use PHP float or PostgreSQL real/double precision for money.
- Store ISO 4217 currency codes and validate supported currencies against a controlled reference table.
- Store original amount and currency. For converted amounts also store rate, rate source, rate timestamp, quote/base currencies, rounding rule and resulting amount.
- Make rounding policy explicit per operation and currency; do not rely on display formatting for accounting calculations.

## Ledger model (conceptual)
- ledger_accounts: chart of accounts, account type, currency policy, parent/control account and status.
- journal_entries: journal identity, effective date, posting date, source type/id, description, status, idempotency key, actor and reversal linkage.
- journal_lines: account, debit, credit, currency, optional counterparty/portfolio/investor dimensions and FX details.
- ledger_periods: open/closed accounting periods and close controls.
- ledger_reversals: explicit relation between original and correcting entries.
- account_balance_projections: rebuildable read model, never the primary financial record.
- reconciliations and reconciliation_items: statement source, period, matching state, exception and resolution metadata.

A posted journal must have at least two lines and debit = credit per currency. Enforce as much as possible in the posting transaction and database constraints/triggers where appropriate. A normal row-level CHECK cannot validate sums across multiple rows; the posting action must perform a locked transactional validation.

## Main domain table groups
- Identity: users, roles, permissions, user_roles, sessions, mfa_methods.
- Investor: investor_profiles, investor_accounts, investor_documents, kyc_cases.
- Trader: trader_profiles, mandates, mandate_assignments.
- Portfolio: portfolios, portfolio_members, investment_positions, valuation_snapshots, assets, strategies.
- Operations: deposit_requests, withdrawal_requests, transactions, payment_attempts, approvals.
- Finance: ledger_accounts, journal_entries, journal_lines, fee_schedules, fee_accruals, expenses, bank_accounts.
- Risk/compliance: risk_assessments, risk_limits, compliance_cases, screening_checks.
- Collaboration: documents, support_cases, messages, notifications.
- Governance: audit_events, outbox_messages, integration_events.

These are logical groups, not a commitment to create every table in the first migration batch. Define ownership and relationships before implementing each module.

## Concurrency and integrity
- Wrap multi-record business operations in DB transactions.
- Use row locks (SELECT FOR UPDATE) or an appropriate concurrency strategy for balance-sensitive posting and state transitions.
- Use unique idempotency keys scoped to actor/provider/operation.
- Enforce valid state transitions in domain actions; do not accept arbitrary status strings from clients.
- Add indexes for foreign keys, status/date queues, tenant/resource scopes and common reporting filters.
- Use cursor pagination or bounded pagination for large activity histories.
- Keep database migrations forward-only in normal deployment; write explicit corrective migrations rather than editing migrations already deployed.

## Data lifecycle
Define classification, retention, deletion, archival, backup and restore rules before production. Keep immutable financial and audit history according to applicable legal requirements. Mask production data in non-production environments and never copy real identity documents into developer fixtures.
