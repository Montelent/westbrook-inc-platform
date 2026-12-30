# Step 35 — Investor portfolio disclosure controls

## Goal

Ensure investor-facing portfolio views expose only active portfolios and the latest unambiguous, independently accepted position snapshot for each instrument.

## Delivered

- Investor queries are restricted to portfolios owned by the authenticated investor profile and with active status.
- Staff retain the broader management view subject to existing permissions.
- Investor positions are selected from the latest source date per instrument.
- If multiple snapshots exist for the latest instrument date, the position is withheld until source reconciliation removes the ambiguity.
- Unreviewed, quarantined or not-yet-reviewed-by-current-time position snapshots are not exposed to investors.
- Internal maker/reviewer IDs, review notes, source references, payload hashes and operational timestamps are removed from investor position payloads.
- The management workspace navigation link is hidden from investor-only views.

## Boundaries

- Investor access remains read-only; no portfolio edits, position capture, trade instructions, funding or withdrawals are exposed.
- Investor portfolio views do not publish indicative valuation runs, concentration analytics, risk assessments or internal review notes.
- This is a holdings disclosure control, not an official investor statement or audited account balance.

## Hosting

The controls use existing authentication, permission checks and database queries. No new infrastructure is required.
