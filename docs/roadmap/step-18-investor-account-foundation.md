# Step 18 — Investor account profile and onboarding foundation

## Objective

Replace the investor portal placeholder with an ownership-scoped investor profile and a controlled management review workflow. Establish a safe account foundation before portfolio holdings, subscriptions, withdrawals, statements or investor money movement are introduced.

## Included scope

- One investor profile per user with a platform-generated opaque investor code.
- Investor-owned draft profile creation and updates with a mandatory update rationale.
- Explicit submission for management review; submitted profile fields are immutable to the investor.
- Independent management approval or rejection with a mandatory review note.
- Rejected profiles can be revised by their owner and resubmitted while retaining the same investor code and profile identity.
- Management can suspend an approved investor profile with a mandatory reason; suspension does not delete the user account or historical profile.
- Investor portal displays only the authenticated investor's own profile and its review status.
- Management/operations register exposes only the fields required for account administration and review.
- Granular permissions for own profile access, profile creation/update/submission, management read/review and suspension.
- Append-only audit events for profile creation, edits, submission, review and suspension.
- In-app notifications for review decisions and suspension, using the Step 16 notification service.
- Database constraints and PostgreSQL triggers for unique ownership/code, allowed lifecycle transitions and immutable identity fields.
- Bounded/paginated management register and rate-limited write routes.

## Data and governance rules

- The profile stores only the minimum contact and classification fields needed for the initial account workflow: investor type, legal/display name, optional organisation name, country code and contact phone.
- Do not collect identity-document images, biometric data, tax identifiers, bank/card details, passwords, payment credentials or proof-of-address evidence in this step.
- No automated KYC/AML, sanctions/PEP screening, suitability assessment, accreditation determination or legal classification.
- Investor profile approval is an internal account workflow state only; it is not a representation that KYC, regulatory onboarding, suitability or investment eligibility has been completed.
- The profile owner cannot approve, reject or suspend their own profile.
- Rejected and suspended records are retained; no profile deletion route is exposed.
- Profile state changes never activate deposits, withdrawals, subscriptions, redemptions, portfolio access or ledger posting.
- Investor data is isolated by authenticated user identity; management access requires explicit permission.
- Notifications are informational and contain no sensitive profile fields.

## Excluded scope

- KYC/AML evidence collection, verification or screening.
- Investment suitability, risk profiling, accreditation or regulatory eligibility.
- Investor account funding, deposits, withdrawals, subscriptions, redemptions or payment-provider integration.
- Portfolio creation, holdings, valuation, performance or investor statements.
- Document uploads, secure messaging and external identity integrations.
- Jurisdiction-specific legal or regulatory determinations.

## Completion gates

- PHP 8.3 and 8.6 test suites and Pint pass.
- Frontend TypeScript checks and Vite production build pass.
- PostgreSQL 18 integration tests prove profile uniqueness, ownership isolation, transition guards and immutable identity/history rules.
- Authorization tests prove investors cannot read or modify other investors' profiles and cannot access management review actions.
- Maker-checker tests prove profile owners cannot review or suspend their own profiles.
- Notifications are tested for correct recipient and event, with no sensitive profile data in payloads.
- Shared-hosting compatibility without Redis, Horizon, persistent workers or Node.js on the production host.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
