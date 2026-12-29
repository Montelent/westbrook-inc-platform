# Step 15 — Compliance case management foundation

## Objective

Implement an internal compliance case register with controlled assignment, append-only case notes, documented case progression and independent closure review.

## Included scope

- Internal compliance case creation with case code, category, subject type/reference, title, summary and manually selected severity.
- Categories for KYC review, AML review, sanctions screening, complaint, transaction review, operational, regulatory and other matters.
- Subject references are opaque internal references only; do not store identity documents, account credentials, payment details or unnecessary personal data in case text.
- Case assignment to an active user with explicit compliance case-management permission.
- Controlled workflow: open, in review, awaiting information, resolved and closed.
- Assignee-managed progress with mandatory notes.
- Independent management closure review; case creator and assignee cannot close their own case.
- Append-only internal case notes with actor and timestamp.
- Granular compliance permissions and separate management review permission.
- Audit events for case creation, assignment, note creation, status progression and closure.
- Compliance register with bounded filters for category, severity, status and assignment.

## Data and governance rules

- This step provides workflow and recordkeeping only; it does not determine legal/regulatory obligations, KYC/AML standards, sanctions lists, escalation thresholds, suspicious-activity filing duties or retention periods.
- Compliance categories and severity are manually selected by authorised staff; no automated legal classification or risk score.
- No identity-document uploads, biometric data, bank credentials, payment card data or sensitive KYC evidence.
- No automated sanctions screening, adverse-media search, transaction monitoring or suspicious activity detection.
- Case notes are internal records and are not investor-facing messages.
- Case notes and closed cases cannot be edited or deleted through the application.
- Closure requires a different reviewer from the case creator and assignee.
- No automatic notification delivery in this step; notification foundation is a later step.
- No compliance status changes to investor/trader accounts, funds, portfolios or ledger entries.

## Excluded scope

- KYC/AML document collection and verification.
- Sanctions screening and regulatory reporting.
- Automated transaction monitoring or suspicious activity detection.
- Legal advice, regulatory classification or filing decisions.
- Case evidence uploads and attachments.
- External regulator, identity provider or screening API integrations.
- Investor messaging or notification delivery.

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- PostgreSQL 18 tests prove case lifecycle, independent closure, append-only notes and immutable closed cases.
- Authorization tests prove trader/investor roles cannot access compliance records and case managers cannot close their own cases.
- Shared-hosting compatibility without Redis, Horizon, VPS or production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
