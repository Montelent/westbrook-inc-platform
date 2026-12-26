# Domain Map and Access Boundaries

This document translates the product scope into domain ownership. Workflows that depend on the company's legal, custody or regulatory model must be validated before implementation.

## Public website and CMS
**Capabilities:** home, about, services, investment approach, risk philosophy, governance, leadership, FAQ, contact, legal disclosures, public registration/login entry points, CMS pages/media/navigation/SEO metadata.

**Boundary:** public content is readable without authentication. Draft content and CMS administration require staff permissions. Public forms must be rate-limited and spam-protected.

## Identity and access
**Capabilities:** authentication, MFA, password reset, session/device management, invitations, account status, KYC case status, role/permission assignment, staff access reviews.

**Initial roles:** public visitor, investor, trader, support, operations, finance, compliance, risk officer, portfolio manager, administrator, super administrator.

**Rules:** role grants broad capability; policies additionally check resource ownership, assignment, status and workflow state. Sensitive actions require step-up authentication and/or approval. No user may approve their own request where separation of duties applies.

## Investor accounts
**Capabilities:** investor profile, account status, onboarding status, contact details, preferences, linked documents, portal access, account activity.

**Rules:** investors can read and update only permitted fields on their own profile. KYC evidence is private and accessible only to specifically authorized staff and the relevant investor.

## Trader operations
**Capabilities:** trader profiles, strategy/mandate assignment, authorized portfolio scope, trading activity import or capture, trade review, performance reporting.

**Rules:** traders see only assigned mandates and approved datasets. Traders cannot administer investor accounts, post ledger entries, approve their own withdrawals or modify role assignments.

## Portfolios and investments
**Capabilities:** portfolio setup, mandates, strategy allocation, holdings, investment subscriptions/redemptions, valuation snapshots, asset classification, lifecycle events.

**Rules:** portfolio changes are permissioned, versioned and audited. Historical valuation snapshots are retained; historical statements must not change silently when a later valuation is corrected.

## Transactions and payments
**Capabilities:** deposit/withdrawal requests, internal transfers, payment instructions, provider callbacks, transaction status, fees, approvals, settlement and exception handling.

**Rules:** model requested, pending review, approved, processing, settled, failed, rejected and reversed states explicitly. Provider callbacks must be authenticated and idempotent. Approval, execution and ledger posting are distinct steps.

## General ledger
**Capabilities:** chart of accounts, journal entries/lines, posting, reversals, period controls, account activity and balance projections.

**Rules:** only authorized finance workflows can post. Posted entries are immutable. Each journal balances per currency. No direct editing of cached account balances. Every posting has a source reference and actor/system identity.

## Treasury, accounting and reconciliation
**Capabilities:** bank/custodian accounts, cash position, statement imports, matching, reconciliation, period close, financial statements, control accounts and exceptions.

**Rules:** reconciliations preserve imported source data and matching decisions. Unmatched items remain visible as exceptions; they are not silently discarded.

## Revenue and expenses
**Capabilities:** fee schedules, fee accrual/calculation, invoices where applicable, expense requests, approvals, payment status and management reporting.

**Rules:** fee calculations are versioned and traceable to an applicable agreement and effective date. Expenses follow approval limits and segregation of duties.

## Analytics and risk
**Capabilities:** portfolio performance, investor reporting, benchmarks, returns, volatility, drawdown, exposure, concentration, liquidity, counterparty and operational risk indicators.

**Rules:** every metric has a definition, period, currency, valuation timestamp, methodology and data-quality status. Distinguish realized from unrealized P/L and verified from estimated or hypothetical data. Never imply guaranteed returns.

## Compliance and documents
**Capabilities:** KYC/AML cases, sanctions/PEP screening integration points, review queues, risk ratings, evidence, disclosures, approvals and retention controls.

**Rules:** access is restricted and audited. Do not store unnecessary sensitive data. Screening vendors and legal obligations are selected only after jurisdictional review.

## Messaging, support and notifications
**Capabilities:** investor support cases, internal notes, announcements, secure messages, email/SMS/in-app notifications and delivery status.

**Rules:** private messages and attachments require resource-level authorization. Notification content must not expose sensitive account or financial details.

## Market data and external integrations
**Capabilities:** market prices, FX rates, broker/custodian/payment integrations, trading platform imports and future external API access.

**Rules:** isolate provider adapters, validate signatures, use idempotency, record source and timestamps, apply timeouts/retries, and preserve raw provider references. External data is not trusted as a command to mutate financial records without validation.

## Audit and reporting
**Capabilities:** append-only business audit trail, security events, exportable operational reports, regulatory/accounting report preparation and administrative activity review.

**Rules:** audit logs are not ordinary application logs. Restrict access, prevent user modification, redact secrets and sensitive payloads, and define retention policy.
