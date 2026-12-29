# Step 16 — Automated in-app notifications

## Objective

Add a shared, persistent in-app notification centre and trigger notifications from selected controlled workflow events.

## Included scope

- Laravel database notification channel with synchronous delivery; no queue worker is required.
- Notification centre showing the user's own latest notifications, unread count, read state and safe internal action links.
- Mark one notification read and mark all own notifications read.
- Shared unread count in authenticated Inertia page props.
- Notifications for compliance case assignment, case progression and independent closure.
- Notifications for trader activity verification/rejection.
- Notifications for trader profile approval/rejection/suspension and mandate/assignment approval/rejection/revocation.
- Notification data contains event key, concise title/body, internal relative action path, subject type/reference and timestamp.
- No notification payload contains passwords, credentials, identity documents, payment details or full case summaries.
- Per-user isolation: a user can only read or mark their own notifications.

## Data and delivery rules

- In-app database notifications are the only delivery channel in this step.
- No SMTP delivery, SMS, push, WhatsApp or third-party messaging.
- Notifications are written synchronously, compatible with shared hosting without Redis or a persistent queue worker.
- A notification is informational and does not itself approve, reject, post, settle or execute a financial/compliance action.
- Marking a notification read does not change the underlying case, activity, mandate, account or ledger state.
- Notifications are retained in the database; retention/archival policy remains a management decision.
- Notification links must be relative application paths and rely on the target route's own authorization.

## Excluded scope

- Email or SMS delivery and provider configuration.
- User-specific notification preferences and digest scheduling.
- Mobile push and WebSocket real-time delivery.
- Notification retention, deletion and archival policy.
- Financial transaction initiation or automated approvals.

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- Tests prove notification ownership, read-state isolation and workflow-triggered delivery.
- Shared-hosting compatibility without Redis, Horizon, VPS or production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
