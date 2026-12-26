# Administration, account governance and audit trail

## Scope
This increment introduces a controlled account-governance workflow. It is not a complete identity lifecycle product and does not implement invitations, HR provisioning, KYC, investor onboarding or financial operations.

## Two-person control
- A permitted administrator submits a status or role-change request with a business reason.
- A different privileged reviewer must approve or reject it.
- Requesters cannot approve their own requests or changes to their own accounts.
- Super-administrator assignment is excluded from this workflow and remains a break-glass provisioning responsibility.
- The last active super-administrator cannot be suspended or closed.

## Audit data
Audit records capture actor, subject, event, reason, before/after account metadata, request IP, user agent and timestamp. Passwords, TOTP secrets, recovery codes, invitation tokens, identity documents and financial payloads must never be recorded.

## Operational controls
- Keep database access restricted and encrypted in transit.
- Back up PostgreSQL and test restoration.
- Review audit access and retention with legal/compliance stakeholders before production.
- The current UI is a first administrative surface, not a substitute for a formal compliance case-management system.
- Invitations and account activation remain a subsequent increment; public self-registration stays disabled.
