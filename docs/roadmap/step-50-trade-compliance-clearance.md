# Step 50 — Manual pre-trade compliance clearance

## Goal

Require independent, current, evidence-backed compliance clearance before an internal trade instruction can be submitted or approved.

## Required screening categories

- Sanctions and restricted-party screening.
- Restricted instrument and dealing-list screening.
- Insider and restricted-person controls.
- Market-abuse and dealing restriction screening.

## Workflow

- A compliance officer records a screening outcome for a draft or submitted order: clear, hold or escalate.
- Each record includes a source reference, findings summary, SHA-256 evidence hash and (for clear outcomes) an expiry.
- A different compliance officer independently accepts or quarantines the evidence.
- The latest clearance for each category must be accepted, clear and unexpired.
- All four categories must pass before a trader can submit an order or management can approve it.
- Newer hold/escalate/quarantined/expired records supersede earlier clearances and block the gate.
- The order maker cannot record or review their own compliance clearance.

## Boundaries

- This is a manual evidence and approval workflow. No sanctions list, KYC, AML, PEP, restricted-party or market-surveillance provider is connected.
- The platform does not determine whether a screening source is complete or legally sufficient.
- An accepted clearance means an internal reviewer accepted the submitted evidence; it is not a regulatory certification.
- Compliance decisions do not execute, route or amend trades.

## Hosting

Synchronous database-backed screening records and review. No external provider API, queue worker, Redis, scheduler, WebSockets or VPS is required.
