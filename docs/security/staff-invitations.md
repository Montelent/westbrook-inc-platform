# Staff invitations and provisioning

## Workflow
1. An authenticated administrator with `users.invite` and confirmed TOTP requests an invitation. The request records the proposed email, display name, non-super-admin role IDs, business reason and requester.
2. A separate administrator with `users.invite` and `roles.manage` reviews the request. The requester cannot approve their own invitation.
3. Approval creates a cryptographically random, 64-character bearer token. Only its SHA-256 hash is persisted. The raw token is sent once in an email and is never written to audit metadata.
4. The invitation expires after 48 hours. Resending rotates the token and invalidates the previous link. Revocation clears the hash and invalidates all outstanding links.
5. Acceptance is rate-limited, validates the token in constant time, locks the invitation row, creates the account and role pivots in one transaction, marks the invitation accepted and writes an audit event.
6. Acceptance verifies the invited email address but creates the account with status `pending`. The user cannot authenticate until an administrator requests and a separate reviewer approves activation through the account-governance workflow.

## Security properties
- Public self-registration remains disabled.
- Super-administrator role assignment is excluded from invitation workflows.
- Invite creation and role selection require a business reason and independent review.
- Token hashes, not raw tokens, are stored. Tokens are single-use, expiring and rotated on resend.
- Passwords must be at least 14 characters and contain mixed case, numbers and symbols.
- The invitation acceptance page uses `Cache-Control: no-store` and `Referrer-Policy: no-referrer`.
- Invitation, review, delivery failure, resend, revocation and acceptance events are audited. Audit records do not include bearer tokens or passwords.
- Mail delivery is synchronous and uses Laravel's configured mail transport. A failed send invalidates the issued token and marks the invitation `delivery_failed`; an authorized administrator can retry after correcting mail configuration.
- Shared-hosting deployments do not require Redis, Horizon or a worker process for this flow.

## Operational requirements
Configure a real authenticated SMTP or supported transactional mail transport, set `APP_URL` to the HTTPS production origin, and verify delivery, SPF, DKIM and DMARC before sending invitations. Do not use the log mail driver in production because invitation messages contain bearer links. Avoid sending test invitations to real staff until the mail configuration and HTTPS origin have been verified.

The invitation token is included in the acceptance URL, so reverse-proxy and web-server access logs must be protected and retained appropriately. Never copy invitation URLs into tickets, analytics, chat, or support logs.

## Not yet included
- Automated scheduled cleanup or status transition for expired invitations. Expired links are rejected at request time; an administrator can resend to issue a new 48-hour link.
- Bulk invitations, external identity provider/SSO, domain allowlists, or organization-wide access certification.
- Production mail transport verification and live Hostinger/Supabase testing.
