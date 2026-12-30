# Step 54 — Institutional investor organisation accounts

## Goal

Extend individual investor profiles with governed institutional organisation accounts and separately approved authorised-user memberships.

## Delivered

- An organisation account can be requested only by the owner of an approved institutional investor profile.
- Organisation account approval is a separate management decision with a mandatory review note and maker-checker separation.
- The primary owner membership is approved or rejected together with the organisation account.
- Existing active investor platform users can be requested as additional members by an approved owner or administrator.
- Every additional membership is independently reviewed by management before access is granted.
- Membership roles: owner, administrator, finance contact and viewer.
- Owner/administrator member revocation requires a reason and preserves the historical membership record.
- Administrator cannot revoke another administrator or the owner.
- Existing portfolios belonging to the approved institutional profile are linked to the organisation account on approval.
- Approved organisation members can view active organisation portfolios through the existing investor portfolio permission.
- Portfolio access requires an approved membership, an approved organisation and an approved primary institutional profile.
- Management-only organisation and membership approval queues.
- Audit events for organisation creation, member requests, approvals/rejections and revocations.

## Access boundaries

- Membership roles currently govern organisation administration and access lifecycle. All approved membership roles have the existing investor portfolio read scope; finance-contact and viewer are not yet granted payment, withdrawal, trading or document-signing authority.
- Invited users must already have an active investor platform account. This step does not create user accounts or send invitations by email.
- Organisation access does not confer authority to deposit, withdraw, subscribe, redeem, trade, change mandates or amend financial records.
- Organisation profile approval is not a KYC, AML, beneficial-ownership, sanctions or legal-entity verification decision.
- No investor money movement or external payment provider is connected.

## Data governance

Organisation accounts and memberships are retained for audit. Their status changes are constrained to explicit approval, rejection, suspension or revocation transitions. PostgreSQL triggers enforce immutable identity and review evidence fields. Application-level guards provide corresponding workflow restrictions.

## Hosting

The workflow uses synchronous Laravel and database operations and remains compatible with shared hosting. No Redis, queue worker, WebSocket service, external identity provider or VPS is required.
