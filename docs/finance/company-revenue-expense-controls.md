# Company Revenue and Expense Controls

## Purpose

Provide a controlled, auditable record of WESTBROOK INC.'s own operating revenue and expenses. These records are separate from investor capital, investor assets, investor liabilities, portfolio assets and investment performance.

This module is an operational subledger and approval workflow. The general ledger remains the accounting source of truth for posted financial amounts.

## Non-negotiable accounting boundaries

- Investor deposits, investor principal, portfolio assets and unrealised/realised investment returns are not company revenue merely because cash is received or a portfolio earns a return.
- Company revenue is limited to an approved contractual or otherwise authorised company entitlement (for example, management fees, performance fees, commissions or service fees).
- A fee must not be calculated or recognised until its governing agreement, fee basis, period, rate, crystallisation event, deductions, tax treatment and approval policy are configured and reviewed.
- Company expenses must not be netted against investor capital or investor assets.
- Every approved item must have a traceable source, currency, effective date, accounting period, evidence/reference and responsible users.
- Approval is not posting. A record is financially posted only when a balanced journal is posted through the existing ledger posting service and the posted journal reference is linked back to the source record.
- Posted records are immutable. Corrections use controlled reversals/adjustments; never silently overwrite posted amounts.

## Revenue record

A revenue item should capture:
- immutable UUID and human-readable reference;
- revenue category (management fee, performance fee, commission, service fee, other approved category);
- counterparty/reference and optional investor/portfolio/trader references where legitimately relevant;
- source document or contractual basis reference;
- currency and exact decimal amount (never binary floating point);
- service/accrual period, effective date and due date where applicable;
- tax/withholding metadata only after jurisdiction-specific accounting policy is approved;
- supporting evidence stored on a private disk/object store, with checksum and metadata;
- preparer, submitter, independent approver, timestamps and rationale;
- workflow status and linked journal entry once posted.

Do not calculate fee amounts from portfolio returns in this first module. Fee calculation requires a separately approved policy engine and tested examples.

## Expense record

An expense item should capture:
- immutable UUID and human-readable reference;
- category, supplier/payee reference and invoice/receipt reference;
- business purpose and description;
- currency and exact decimal amount;
- invoice date, effective date, due date and accounting period;
- optional department/cost centre and budget reference;
- supporting invoice/receipt evidence with checksum and private access controls;
- preparer, submitter, independent approver, timestamps and rationale;
- workflow status and linked journal entry once posted.

Do not store card numbers, bank login credentials, PINs or unnecessary identity documents.

## Workflow and separation of duties

Recommended states:
- `draft`: editable by the preparer;
- `in_review`: submitted and locked for independent review;
- `rejected`: returned with a mandatory reason; a corrected version is a new revision or a controlled return-to-draft before approval;
- `approved`: independently approved but not yet posted;
- `posted`: linked to a successfully posted ledger journal and immutable;
- `cancelled`: cancelled before posting with a mandatory reason.

Controls:
- The preparer cannot approve their own item.
- Approval permission is separate from preparation and posting permissions.
- Posting is a separate action and revalidates the approved source record, accounting period, currency, ledger mapping and amount.
- Idempotency keys prevent duplicate journal creation on retries.
- Approval and posting actions are audited.
- Approval limits and multi-level approval thresholds must be configurable only after management defines a formal delegation-of-authority matrix; do not invent thresholds.
- A rejected or cancelled item cannot be posted.
- The linked journal must use the existing double-entry posting workflow and cannot be edited through this module.

## Ledger integration

The module must not write directly to journal tables. It should create a balanced journal draft through the existing journal service, submit it for independent ledger approval, and post only through the existing posting controls.

Candidate accounting patterns (to be confirmed by the appointed accountant):
- accrued revenue: debit approved receivable/accrual account, credit company revenue;
- cash receipt: debit company cash, credit approved receivable;
- expense accrual: debit approved expense account, credit payable/accrual account;
- expense settlement: debit payable, credit company cash.

These are conceptual examples, not a chart of accounts or accounting-policy decision. Do not seed account codes or assume IFRS/local tax treatment.

Investor/client money must use separately designated control accounts and must never be mapped to company revenue or expense accounts by this workflow.

## Reporting

Initial reporting should distinguish:
- draft, pending approval, approved-not-posted and posted totals;
- cash-basis movements versus accruals where policy supports both;
- revenue and expense by category, currency, department and period;
- source record totals from posted-ledger totals, with visible reconciliation exceptions.

Reports must label currency, period, accounting basis, source and posting status. Multi-currency totals must not be combined without an approved FX rate source, timestamp, conversion methodology and rounding policy.

## Security and data handling

- Use granular permissions for revenue/expense read, create, submit, approve, post, cancel and evidence access.
- Enforce ownership/department scope in policies, not only UI filtering.
- Store evidence privately; do not expose public storage URLs.
- Audit all material field changes, approvals, evidence access where feasible, journal linkage and cancellation.
- Apply file type/size limits, malware scanning before production, retention rules and backup controls.
- Keep financial evidence and audit history immutable after posting.

## Explicit exclusions

This module does not implement payment initiation, bank connectivity, investor deposits/withdrawals, fee calculation, tax calculation, payroll, vendor onboarding, automatic journal posting, FX conversion, budgets, or real-money settlement.

## Current implementation status

The first implementation slice currently provides:

- One company-financial-item table with a strict `revenue` / `expense` discriminator, fixed-precision amount, currency, effective date, accounting period, two explicitly selected ledger accounts, source reference, idempotency key, maker/reviewer metadata and optional linked journal.
- Revenue requires an income account and asset counter-account; expense requires an expense account and liability counter-account. Both must be active, non-control accounts and currency-compatible.
- Maker-owned draft submission, independent approval/rejection and audit events.
- A journal draft is created only after item approval, through the existing journal service. The source record is linked to that draft, which must then pass the existing independent journal review and posting workflow.
- The source item is marked posted only after the linked journal is actually posted. Approved financial fields and posted records are protected at the model layer; PostgreSQL adds database-level immutability guards.
- Company-item create, submit, approve and journal-link permissions are separate. The standard Finance role receives read/create/submit/review permissions but not company-item ledger-posting authority.

Not yet implemented in this slice: private evidence upload/storage, cancellation workflow, revisions after rejection, configurable approval thresholds, fee calculations, invoice/payment settlement, revenue/expense reports and cash/accrual reporting. The source reference is metadata only; it is not proof of evidence attachment. These remain follow-on work and must not be represented as available in the UI or production. The account pair is selected explicitly per item and is not a substitute for accountant-approved posting policy. No fee, tax, FX or account mapping policy is assumed.

## Acceptance criteria

1. Company revenue and expenses are structurally separate from investor/portfolio money.
2. Amounts use fixed-precision decimal storage and currency references.
3. Draft, review, approval, rejection, cancellation and posting transitions are validated at application and database layers where supported.
4. Maker-checker and separate posting permissions are enforced server-side.
5. Duplicate submission/posting retries are idempotent.
6. Posting uses the existing ledger service; no direct journal-table writes.
7. Posted records and their evidence references cannot be silently changed or deleted.
8. Tests cover authorization, state transitions, amount precision, currency/period validation, duplicate requests, ledger linkage and audit events.
9. No default account mapping, approval threshold, tax rule or fee policy is invented.
10. PostgreSQL integration tests and shared-hosting-compatible migration/runtime checks are included.
