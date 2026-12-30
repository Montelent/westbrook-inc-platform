# Step 34 — User-initiated portfolio risk escalation

## Goal

Allow authorised risk staff to convert a verified portfolio concentration-limit breach into a tracked risk observation, with an explicit human decision.

## Delivered

- Escalation is available only when the latest accepted portfolio exposure assessment currently reports a breach.
- Observation records retain portfolio scope, metric, observed value, unit, valuation date and valuation-run source reference.
- Severity and explanatory description must be supplied by the authorised user.
- Duplicate observations for the same portfolio, metric and valuation run are prevented.
- The observation enters the existing risk observation lifecycle for independent review and resolution.
- No automatic escalation occurs merely because a valuation or assessment is generated.

## Boundaries

- This is a human-initiated workflow, not an automatic alert, trade block, order rejection or compliance case.
- The risk observation is not proof of a regulatory breach or a recommendation to trade.
- Severity is selected by authorised staff and is not inferred by the platform.
- Existing risk-observation maker-checker and resolution controls remain applicable.

## Hosting

The escalation is synchronous and transaction-backed. No background worker, notification service or external risk engine is required.
