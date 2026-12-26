# Authentication and access control
## Authentication
- Laravel Fortify provides login, logout, password reset, email verification, password confirmation and TOTP two-factor authentication.
- Public self-registration is disabled. No public account-creation route is registered.
- The custom Eloquent auth provider only retrieves accounts with status `active`; pending, suspended and closed accounts cannot authenticate.
- Email verification is required before portal routes are accessible.
- Login throttling is applied per normalized identity + IP, with an additional per-IP ceiling. TOTP challenges have a separate limiter.
- Passwords use Laravel's configured hasher and a minimum 14-character mixed-case / numeric / symbol default. Fortify encrypts TOTP secrets and recovery codes before persistence.
## Roles and permissions
System roles are seeded idempotently: `super-admin`, `management`, `investor`, `trader`, `compliance`, `finance`, `operations`, and `risk-officer`.
Permissions are enforced through Laravel Gates and the `can` middleware. The super-admin role is an explicit bypass. Frontend visibility is never treated as authorization.
Investor permissions do not include staff finance, trading, management, compliance, operations or risk access. All sensitive operations still require dedicated policies, validation and audit events.
## Privileged MFA
All portal roles, including investor, super-admin, management, trader, compliance, finance, operations and risk-officer, cannot enter their portal workspaces until TOTP is enabled and confirmed. This protects investor accounts as well as staff accounts. They are redirected to Account Security. Fortify requires password confirmation before 2FA settings can be changed.
Every role seeded by the platform is covered by the MFA gate.
## First administrator
Run `php artisan db:seed --class=RolePermissionSeeder`, then run `php artisan platform:admin:create` from a trusted shell. The command prompts for email, name and password using hidden terminal input, requires a strong password and creates no default account. It does not accept a password argument. The first administrator must configure TOTP before entering staff workspaces.
## Production controls still required
Configure and test production email, HTTPS and secure cookies, backups, monitoring, authentication alerting, privileged role-change auditing, account suspension/offboarding, and secure MFA recovery. Do not put credentials in source control, command arguments, chat or deployment logs. This stage contains no live money movement or trade execution.
