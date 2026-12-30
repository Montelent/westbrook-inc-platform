# Step 44 — External trade settlement reconciliation register

## Goal

Record and independently review settlement information reported by an external broker, custodian or statement for an already accepted execution fill.

## Delivered

- One immutable settlement report per accepted execution fill.
- External settlement reference, settled/failed state and settlement date.
- Gross amount, same-currency fee, net cash movement, currency and derived inflow/outflow direction.
- Gross amount must reconcile to accepted fill quantity × execution price.
- Settled net cash must reconcile to gross plus fees for buys or gross less fees for sells.
- Failed settlements must report zero net cash movement.
- Settlement currency must match the execution fill currency.
- Cross-currency fees are blocked pending separate FX reconciliation.
- Immutable source reference and SHA-256 payload hash.
- Independent accept/quarantine review with maker-checker separation.
- Audit events and settlement status in trader/management order views.

## Critical boundary

The platform records an external settlement report. It does not initiate or perform settlement, transfer cash, move custody, post accounting journals or update investor balances.

An accepted settlement report means the internal reviewer accepted the submitted evidence record. It is not proof of cash receipt/payment unless independently matched to official bank/custodian statements and the relevant cash reconciliation process.

## Remaining reconciliation

- Match settlement reports to official bank/custodian cash statements.
- Reconcile cross-currency fees, FX differences, taxes and other charges separately.
- Update cash snapshots using the existing portfolio cash governance workflow.
- Update position snapshots using the existing portfolio position governance workflow.
- Record and investigate settlement failures, reversals, corrections and unmatched statement items.
- Build a separately approved settlement lifecycle before connecting any external settlement API.

## Hosting

Synchronous database-backed records and reviews. No external payment rail, worker, Redis, scheduler, WebSockets or VPS is required.
