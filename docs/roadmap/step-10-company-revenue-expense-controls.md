# Step 10 — Company revenue and expense controls

**Status:** In progress — design and accounting boundaries.

## Objective

Build management-controlled company revenue and expense registers with maker-checker approvals and auditable integration to the double-entry ledger.

## Scope

- Company revenue register for authorised management fees, performance fees, commissions, service fees and other approved company income.
- Company expense register for operating, professional, technology, legal, compliance and administrative expenses.
- Private supporting evidence and immutable source references.
- Draft, submission, independent review, approval/rejection, cancellation and ledger-posting lifecycle.
- Separate read, prepare, approve and post permissions.
- Reconciliation between source records and posted journal entries.
- Management reporting by period, category, currency and status.

## Dependencies

- Step 6 double-entry ledger foundation.
- Step 7 independent journal approval and posting controls.
- Step 8 treasury statement ingestion.
- Step 9 bank reconciliation workflow (currently under validation; Step 10 is stacked on its branch and remains unmerged).

## Delivery sequence

1. Confirm accounting and delegation-of-authority assumptions; do not invent approval limits or tax treatment.
2. Implement revenue/expense schema, fixed-precision amounts, categories, evidence metadata and workflow state constraints.
3. Add policies and granular permissions, including maker-checker separation.
4. Add service layer with idempotent journal-draft creation and controlled posting through the existing ledger services.
5. Add management UI and filtered registers.
6. Add audit, PostgreSQL trigger tests, application tests and documentation.
7. Verify that investor capital and portfolio returns cannot be misclassified as company revenue.

## Out of scope

- Automated fee calculations or crystallisation.
- Payment initiation, deposits, withdrawals or bank API connections.
- Payroll, tax calculation, FX conversion or automatic settlement.
- Direct writes to journal tables.
- Production real-money operation before legal, accounting, regulatory and independent security approval.

## Completion gate

All workflows must pass PHP 8.3/8.6 tests, Pint, TypeScript, Vite production build and PostgreSQL integration tests. The module must remain compatible with the shared-hosting deployment profile and must not require Redis, Horizon, a VPS or a production Node runtime.
