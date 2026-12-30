# Step 40 — Portfolio cash account and balance foundation

## Goal

Create a governed register for portfolio cash account references and balance snapshots to support later liquidity, reconciliation and pre-trade controls.

## Delivered

- Portfolio-bound cash account references with custodian, currency, account type and masked reference only.
- Ledger and available balance snapshots with as-of timestamp, source reference and SHA-256 payload hash.
- Immutable snapshot records and one immutable accept/quarantine review per snapshot.
- Maker-checker enforcement prevents the recorder from reviewing their own snapshot.
- Management and risk permissions, audit events and a dedicated management screen.
- Available balance cannot be negative; ledger balance can represent a negative balance where an overdraft or accounting position exists.

## Sensitive-data boundary

Only masked account references are stored. The application must not collect full bank account numbers, card details, online banking credentials, payment tokens or passwords in this workflow.

## Boundaries

- No bank API, open-banking connection, payment rail, deposit, withdrawal, transfer or cash movement is enabled.
- A reviewed snapshot is an internally accepted record, not an independently reconciled bank statement or proof of funds.
- No cash availability, buying-power or order settlement check is yet connected to trade order approval.
- No double-entry accounting treatment is inferred from these snapshots.

## Hosting

The register and review process are synchronous and database-backed. No worker, Redis, scheduler or external banking integration is required.
