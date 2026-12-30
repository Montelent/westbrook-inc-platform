# Step 39 — Independent trade order review checklist

## Goal

Require an explicit human attestation across core operational checks before an internal trade instruction can be marked approved.

## Required attestations

- Mandate and portfolio scope confirmed.
- Cash availability or sell holdings checked.
- Applicable risk limits reviewed.
- Market conditions and price basis reviewed.
- Compliance and sanctions checks completed.
- Settlement and custody readiness confirmed.

## Controls

- All six checklist items must be explicitly confirmed before approval.
- An independent reviewer note remains mandatory.
- The order creator cannot approve their own instruction.
- Checklist values and reviewer identity/time are retained with the order instruction.
- PostgreSQL constraints prevent an approved order instruction without all required attestations.
- Rejected instructions do not require approval attestations.

## Boundaries

These are human attestations, not automated verification of cash, holdings, risk, compliance, market or settlement systems. The platform does not infer that a checked item is factually correct.

Approval remains an internal instruction state only. No broker/exchange routing, execution, settlement, custody movement or investor capital allocation is enabled.
