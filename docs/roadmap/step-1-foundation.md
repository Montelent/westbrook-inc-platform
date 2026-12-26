# Delivery Roadmap

## Step 1 — Architecture and repository foundation
**Goal:** agree the system boundaries and establish a safe, reviewable base before building financial workflows.

Deliverables:
- documented architecture and technology decisions;
- domain map and role/access boundaries;
- PostgreSQL conventions and conceptual ledger model;
- security and financial control baseline;
- delivery phases and acceptance gates;
- repository conventions and CI expectations;
- Laravel application scaffold in a follow-on implementation commit once PHP/runtime and deployment target are confirmed.

Acceptance gates:
- no production credentials or real investor data in Git;
- architecture decisions and unresolved assumptions are explicit;
- financial source of truth and approval boundaries are documented;
- branch and PR are reviewable; main remains unchanged until approval.

## Step 2 — Secure operational MVP
- Laravel application setup, authentication, MFA and role/policy foundation.
- Public corporate website and CMS.
- Investor onboarding/profile and investor portal shell.
- Staff, investor and trader management.
- Portfolio/mandate foundation.
- Deposit and withdrawal request/approval workflows.
- Double-entry ledger, posting controls, reversals and audit events.
- Initial statements, transaction history and management dashboards.
- Automated tests for authorization and financial invariants.

**Gate:** do not accept real funds or represent balances as live until ledger, payment, custody and reconciliation workflows have been independently reviewed and legally approved.

## Step 3 — Operations, reporting and controls
- Full trader workspace and mandate-level access.
- Treasury, bank/custodian statement import and reconciliation.
- Fee accruals, revenue and expense approvals.
- Accounting periods and financial reporting.
- Performance and risk analytics with documented methodology.
- Compliance/KYC case management and document retention.
- Notifications, secure messaging and operational exports.

## Step 4 — Integrations and advanced capabilities
- Payment, bank, custodian, broker and market-data adapters.
- FX rate sourcing and multi-currency reporting.
- Trading-platform imports where authorized.
- Advanced portfolio/risk modelling and benchmark comparisons.
- External API, institutional account capabilities and mobile experience if justified.
- AI-assisted insights only with provenance, review controls and clear separation from authoritative financial records.

## Delivery discipline
- Deliver in small pull requests against a dedicated feature branch.
- Require CI checks and review before merge.
- Each module ships with migrations, policies, tests, audit coverage and documentation.
- No real-money workflow ships without maker-checker controls, idempotency, reconciliation and end-to-end tests.
- No financial performance claim ships without methodology, data provenance, period and status labels.
