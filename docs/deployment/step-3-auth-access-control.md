# Step 3 — Authentication and access control
## Included
- Fortify login/logout, password reset, email verification, password confirmation and TOTP MFA.
- No public registration.
- Active-account-only authentication provider.
- Role and permission seeder with Laravel Gate enforcement.
- Separate investor, management, trading, compliance, finance, risk and operations route boundaries.
- Mandatory confirmed TOTP for privileged staff roles.
- Interactive initial administrator command.
- Login and TOTP rate limits.
## Commands
```sh
php artisan migrate
php artisan db:seed
php artisan platform:admin:create
```
The administrator command prompts interactively. Do not pass passwords as command arguments or store them in shell history.
## First administrator onboarding
1. Seed roles and permissions.
2. Run the interactive administrator command from a trusted shell.
3. Configure and test production mail delivery.
4. Sign in with the provisioned account.
5. Open Account Security, enable TOTP, scan the QR code and confirm using a current authenticator code.
6. Store recovery codes in an approved password manager or secure offline vault.
7. Verify privileged workspace access is blocked before MFA and allowed after confirmation.
## Deployment gates
- Configure APP_DEBUG=false, unique APP_KEY, HTTPS and secure session cookies.
- Confirm Hostinger pdo_pgsql and outbound TLS access to Supabase.
- Use a shared rate-limit store if multiple application instances are deployed.
- Configure monitoring for authentication failures, lockouts and role changes.
- Review staff onboarding/offboarding, password recovery and MFA recovery.
Portal screens are placeholders. Investment execution, payment processing, deposits, withdrawals and ledger posting remain disabled.
