# Step 60 — Institutional compliance monitoring and escalation

## Delivered
- Organisation-scoped dashboard for accepted and pending obligations.
- Request-driven classification: overdue, due soon (configurable, default 30 days), upcoming and no due date.
- Idempotent creation of high-severity internal exceptions for accepted obligations past their recorded due date.
- Assignment to the responsible organisation member where available.
- Independent management review/resolution, immutable review history and governance audit events.
- Shared-hosting-compatible operation without a scheduler, queue worker, Redis or external service.

## Boundaries
- Overdue exception creation runs when the dashboard is viewed; it is not continuous and can be delayed until the next visit.
- Set INVESTOR_COMPLIANCE_DUE_SOON_DAYS to change the internal warning window. This is not a legal deadline calculation.
- No legal applicability assessment, statutory deadline calculation, filing submission, regulator notification, outbound email/SMS or compliance certification.
- Resolution is an internal decision, not proof the obligation was fulfilled. Escalation is represented by severity, assignment and review workflow; no automated escalation ladder or delivery is claimed.
- No tests, CI or manual verification were run at the user's instruction. This implementation is unverified and not production-certified.