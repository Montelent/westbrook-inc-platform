# Security, Authorization and Financial Controls

This is the minimum design baseline. It is not a certification or a substitute for a security assessment, legal advice or a regulatory compliance program.

## Authentication and sessions
- Use Laravel's supported authentication stack and secure server-side sessions.
- Require MFA for staff and privileged users; support stronger step-up checks for sensitive operations.
- Apply secure, HttpOnly, SameSite cookies and TLS-only production sessions.
- Rate-limit login, password reset, verification, registration and sensitive endpoints.
- Revoke sessions and tokens on account suspension, credential reset and security events.
- Avoid long-lived personal access tokens; scope and expire integration credentials.

## Authorization
- Deny by default.
- Use policies and gates on every protected resource and action.
- Enforce investor ownership and trader mandate assignment in server-side queries and policies.
- Separate roles for operations, finance, compliance, risk and platform administration.
- Use approval limits, maker-checker controls and separation of duties.
- A user must not approve their own withdrawal, expense, journal or other controlled request.
- Test authorization for both allowed and denied cases, including cross-account ID substitution.

## Financial workflow controls
- Separate request, approval, execution/settlement and ledger posting.
- Require idempotency for provider callbacks and retryable payment commands.
- Lock affected records during balance-sensitive operations.
- Prevent negative or over-limit outcomes through domain rules and transactional checks.
- Post balanced double-entry journals only.
- Never update posted journals or balances in place; reverse and repost with linkage.
- Record who initiated, approved, executed and posted each controlled action.
- Reconcile internal records with external bank/custodian/provider statements.

## Data protection
- Keep identity documents, statements and private correspondence in private object storage.
- Authorize every document view/download; use short-lived signed URLs only after authorization.
- Validate upload size, MIME type and file signature; scan uploads where supported.
- Encrypt data in transit and use managed encryption at rest.
- Keep secrets in deployment secret storage, never in source control or logs.
- Minimize collection and redact sensitive fields from logs, traces, notifications and error reports.
- Establish retention, deletion, subject access and incident-response procedures with counsel.

## Application and infrastructure
- Validate all input server-side; escape output and use parameterized database access.
- Protect state-changing browser routes with CSRF controls.
- Configure trusted proxies/hosts carefully and use secure headers and a restrictive Content Security Policy.
- Keep dependencies patched; run dependency audits and static analysis in CI.
- Separate production, staging and development credentials and infrastructure.
- Restrict database network access and use least-privilege database roles.
- Back up PostgreSQL, test restores and document recovery objectives.
- Monitor failed jobs, suspicious access, repeated authorization failures and privileged changes.

## Audit trail
Capture security and business audit events with actor/system identity, action and target resource, timestamp and correlation/request ID, outcome and reason, approval chain where applicable, and minimal before/after values needed for accountability.

Do not log passwords, tokens, full payment credentials, private keys or unnecessary identity-document contents. Restrict audit access and make application-level audit events tamper-resistant.

## Compliance and jurisdiction
Before enabling investment solicitation, accepting funds, custody, discretionary management or trading on behalf of clients, obtain qualified Nigerian and any other relevant jurisdictional legal/regulatory advice. Confirm licensing/permissions, custody and safeguarding arrangements, KYC/AML obligations, disclosures, client-money treatment, complaints handling and reporting. The software must not imply that a technical control grants regulatory authorization.
