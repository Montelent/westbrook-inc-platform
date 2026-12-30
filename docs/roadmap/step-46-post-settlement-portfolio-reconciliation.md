# Step 46 — Post-settlement portfolio snapshot reconciliation

## Goal

After an external fill, settlement report and official statement line have all been independently accepted, capture the actual custodian-reported portfolio position and cash balances as new governed snapshots.

## Delivered

- Requires accepted execution fill, settled/accepted settlement report and accepted official statement match.
- Requires an active portfolio cash account whose masked reference and currency match the accepted statement line.
- Records the actual post-settlement position quantity from custodian evidence through the existing portfolio position snapshot service.
- Records actual ledger and available cash balances through the existing portfolio cash snapshot service.
- Captures separate SHA-256 hashes for position and cash evidence.
- Creates an immutable reconciliation linking fill, settlement, statement match, position snapshot and cash snapshot.
- The position and cash snapshots remain unreviewed until their existing independent review workflows accept them.
- Final reconciliation acceptance requires the statement match and both new snapshots to be independently accepted.
- Maker-checker review and audit events are retained.

## Important boundaries

- The platform does not calculate the new cash balance or position quantity from the trade fill. An authorized operator must enter the actual values shown by the official custodian/bank statement.
- This workflow does not transfer money, settle trades, post accounting entries, move custody or update investor balances automatically.
- It does not prove that the submitted source is authentic; the reviewer must inspect the official evidence outside the application.
- Failed settlements cannot be used to create post-settlement position/cash snapshots through this workflow.
- Snapshot capture does not replace accounting ledger posting, bank reconciliation, custody reconciliation or independent financial control review.

## Hosting

Synchronous reuse of existing database-backed portfolio snapshot services. No external integration, worker, Redis, scheduler, WebSockets or VPS is required.
