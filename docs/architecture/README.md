# WESTBROOK INC. Platform Architecture

## Architecture decision
Build one Laravel application as a modular monolith, backed by PostgreSQL. The public corporate website, investor portal, management portal and trader portal are separate user experiences over one governed application and one authoritative domain model.

Do not begin with microservices. Financial workflows require consistent authorization, auditability and transactional integrity. A modular monolith keeps those controls enforceable inside database transactions while preserving domain boundaries for later extraction if scale or operational independence justifies it.

## Proposed technology

| Concern | Choice | Notes |
|---|---|---|
| Backend | Laravel, current supported stable release at implementation time | Domain services, policies, jobs, notifications, validation |
| Database | PostgreSQL | Authoritative transactional store; constraints and NUMERIC precision |
| UI | Vue 3 + TypeScript + Inertia.js | Shared Laravel session/auth and typed, server-driven page props |
| Styling | Tailwind CSS + accessible component primitives | Responsive institutional design system |
| Cache / queues | Redis | Cache, queue transport, rate limits and distributed locks; not financial source of truth |
| Queue operations | Laravel Horizon where Redis queues are used | Monitoring and controlled workers |
| Realtime | Laravel Reverb when required | Private channels only; authorization on every channel |
| Charts | Apache ECharts | Portfolio, performance and risk visualizations |
| Files | S3-compatible private object storage | Private-by-default documents and expiring authorized downloads |
| Tests | Pest or PHPUnit | Unit, feature, authorization and financial invariant tests |
| API contract | Laravel API resources + OpenAPI where integrations require it | Versioned integration surface |

Exact framework/runtime versions, deployment target and managed-service providers are implementation-time decisions. Pin versions in Composer/npm lockfiles once the runtime is selected.

## Application surfaces
- **Public website:** public pages, corporate information, investment approach, governance, disclosures, contact and CMS-managed content.
- **Investor portal:** own account, portfolio, statements, deposits/withdrawals, documents, notifications and support.
- **Management portal:** investor/trader administration, approvals, portfolios, ledger, treasury, accounting, compliance, reports, staff and audit.
- **Trader portal:** assigned mandates, authorized trading activity, performance submissions and reporting. No access to investor administration, ledger mutation or self-approval.

These are route/layout boundaries, not separate applications. Each surface must enforce server-side permissions; hiding navigation is never an authorization control.

## Domain modules
- Identity & Access
- Investor Accounts
- Trader Operations
- Portfolio & Mandate Management
- Investment Operations
- Transactions & Payments
- General Ledger
- Treasury & Reconciliation
- Accounting & Financial Reporting
- Revenue & Expenses
- Performance Analytics
- Risk Management
- Compliance & KYC/AML
- Documents
- Messaging & Support
- Notifications
- Public Website & CMS
- Market Data Integrations
- Audit & Observability

Keep business logic grouped by domain. Suggested internal elements include Models, Actions, Policies, Data, Events, Listeners, Jobs and Services. Avoid a generic services dumping ground and cross-module writes that bypass the owning module's actions.

## Request and data flow
1. HTTP request enters a named route and authenticated/guest middleware stack.
2. Form Request validates shape and basic input constraints.
3. Policy authorizes the actor against the target resource and requested operation.
4. An application action/use-case coordinates the workflow.
5. Domain rules validate state transitions and business invariants.
6. A database transaction persists the complete state change.
7. Domain events/outbox records are written in the same transaction when asynchronous side effects are required.
8. Queue workers deliver notifications, generate reports or call external providers idempotently.
9. Audit records capture actor, action, target, timestamp, correlation ID and relevant before/after metadata, excluding secrets and unnecessary sensitive data.

## Financial source of truth
The general ledger is the authoritative record for posted financial movements. Investor-facing balances and management summaries are derived views, not editable balance fields.

- Use double-entry journal entries with debit total equal to credit total per currency.
- Store monetary values as PostgreSQL NUMERIC, never binary floating point.
- Draft entries may be edited under controlled permissions; posted entries are immutable.
- Correct posted entries with linked reversal and replacement entries, never by deleting or silently editing history.
- Preserve transaction currency, functional/reporting currency, FX rate, rate source and rate timestamp where conversion occurs.
- Use idempotency keys for payment/provider callbacks and externally retried commands.
- Lock or serialize balance-sensitive operations to prevent concurrent overdraw/double posting.
- Reconciliation must compare internal records with bank, custodian or payment-provider statements.
- Ledger balances must be reproducible from journal lines; cached balance tables are rebuildable projections.

The legal treatment of client assets, investor liabilities, custody accounts and revenue must be confirmed with qualified accounting and legal professionals before production configuration.

## Cross-cutting quality attributes
- Least-privilege access and deny-by-default policies.
- Explicit approval workflows and separation of duties.
- Full auditability of privileged and financial actions.
- Secure private document storage.
- Accessible responsive UI and consistent design tokens.
- Observability: structured logs, request/correlation IDs, queue failure monitoring and alerting.
- Resilience: retries with backoff, idempotency, timeouts and failure review.
- Data retention, backup, restore testing and incident response procedures.
- Performance budgets, pagination and indexed query paths.

## Deployment shape
- Laravel web process behind a TLS-terminating reverse proxy/load balancer.
- Managed PostgreSQL with automated backups and point-in-time recovery where available.
- Redis for queues/cache/locks.
- Separate queue worker process; scheduler process for scheduled tasks.
- Private object storage for uploaded documents and generated statements.
- Centralized logs and error monitoring.
- CI pipeline for formatting, static analysis, tests, dependency/security checks and build validation.

Do not store production credentials in the repository. Provide .env.example with names and safe placeholders only.
