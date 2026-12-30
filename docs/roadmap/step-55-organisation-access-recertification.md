# Step 55 — Institutional organisation access recertification

## Goal

Provide a recurring, independently reviewed control to confirm that authorised institutional investor members still require access.

## Delivered

- Semiannual access-review cycles identified as calendar-year H1/H2.
- Management recertification queue for approved memberships across approved organisations.
- Mandatory reviewer rationale and one immutable decision per membership per cycle.
- Retain or revoke decisions.
- Revocation updates the membership's controlled status and immediately removes its organisation portfolio access.
- Reviewers cannot recertify memberships in an organisation where they are themselves an approved member.
- Primary owner revocation is blocked until a dedicated ownership-transfer workflow exists.
- Access-review evidence is retained in an append-only table and included in governance audit events.

## Boundaries

- This is a manual review queue, not an automated reminder or scheduler.
- It does not automatically revoke memberships when a cycle expires; management must record a decision.
- The control does not verify legal authority, beneficial ownership, KYC/AML status or investor suitability.
- Existing approved memberships remain active until revoked or the organisation/profile is suspended.

## Hosting

All actions are synchronous database-backed operations and require no queue worker, Redis, scheduler, external identity provider or VPS.
