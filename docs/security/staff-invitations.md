# Staff invitation and provisioning controls

## Scope

Staff invitations are a controlled account-provisioning path. Public self-registration remains disabled. Investor onboarding and super-administrator provisioning are intentionally separate workflows.

## Approval sequence

1. An administrator with `users.manage` submits the staff member's name, email, allowed staff role IDs and a business justification.
2. The invitation is persisted as `pending_approval`. No invitation email is sent at this point.
3. A different administrator with `roles.manage` approves the request.
4. Approval generates a cryptographically random token. The database stores only its SHA-256 hash.
5. The email contains the invitation URL. The token is valid for 48 hours and is single-use.
6. The invitee chooses a password. Acceptance creates an active, email-verified account, attaches the approved roles and records the acceptance audit event in the same database transaction.

The requester cannot approve their own invitation. The invitation path rejects the `super-admin` and `investor` roles.

## Token lifecycle

- Token material is generated server-side and never stored in plaintext.
- Resending rotates the token; the previously issued link becomes invalid.
- Acceptance and cancellation clear the token hash.
- Expired, cancelled, already accepted and malformed invitations cannot create an account.
- Public show and acceptance endpoints are rate limited.

## Mail configuration

Configure the Laravel mail transport with environment variables appropriate to the selected SMTP provider:

- `MAIL_MAILER`
- `MAIL_HOST` (or a provider-supported `MAIL_URL`)
- `MAIL_PORT`
- `MAIL_USERNAME`
- `MAIL_PASSWORD`
- `MAIL_SCHEME` (use the SMTP/TLS scheme required by your provider)
- `MAIL_FROM_ADDRESS`
- `MAIL_FROM_NAME`

Keep SMTP credentials in the deployment environment, not in Git or application source. On Hostinger shared hosting, use the SMTP host, port, TLS mode and sender identity supplied by the mail provider or hosting account. Confirm that outbound SMTP is permitted by the hosting plan. Use a verified sender domain and configure SPF, DKIM and DMARC before production use.

Invitation delivery currently runs synchronously after approval. If delivery fails, the invitation is marked `delivery_failed`; an authorized reviewer can issue a fresh token after mail configuration is corrected. Do not repeatedly resend while diagnosing provider rejection or rate limits.

## Operational verification

Before enabling this workflow in a live environment:

- Verify SMTP delivery to external mailboxes and check spam placement.
- Verify expired, cancelled, replayed and previously rotated tokens are rejected.
- Verify the invitee can only receive the role set approved by the second administrator.
- Verify audit records are created for request, approval, cancellation and acceptance.
- Verify MFA enrollment and recovery for invited privileged staff.
- Verify production HTTPS and the correct `APP_URL`; invitation links are generated from Laravel's configured application URL.
- Confirm mail credentials and app keys are managed as deployment secrets.

This workflow is not a substitute for identity proofing, background checks, legal authorization or investor KYC. No real investor data or financial operations should be enabled on the basis of this feature alone.
