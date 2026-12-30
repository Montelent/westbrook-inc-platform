# Step 48 — Trading audit CSV exports

## Goal

Provide controlled, date-bounded, auditable exports of institutional trading workflow records.

## Export sets

- Trade order instructions and latest pre-trade cash/holdings and risk-check outcomes.
- External settlement reports, cash direction, gross/fee/net amounts and reviewer decisions.
- Official broker/custodian statement matches, mismatch reasons and reviewer decisions.
- Trading operations exceptions, assignments and documented resolution details.

## Controls

- Management-only export permission.
- Required start/end dates with a maximum 366-day range.
- Streamed CSV responses; files are not written to a public storage directory.
- Every export is recorded in the governance audit trail with date range and row count.
- Text fields are protected against common spreadsheet formula injection prefixes.
- Full bank account numbers, credentials and authentication secrets are not exported.
- Private/no-store and nosniff response headers.

## Boundaries

Exports are audit extracts, not signed financial statements, regulatory filings, investor account statements or audited performance reports. The underlying records remain subject to their source review status and the organisation's data-retention and access policies.

## Hosting

Uses synchronous streamed HTTP responses and database cursors. No queue worker, Redis, scheduler, external storage or VPS is required.
