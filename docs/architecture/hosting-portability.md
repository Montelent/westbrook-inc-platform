# Hosting Portability and Deployment Profiles

## Objective
Hostinger is the initial test environment, not a permanent provider decision. The application must remain portable across compatible shared hosting, VPS/dedicated servers and managed cloud platforms.

Portability does not mean every shared-hosting plan can run every Laravel capability. The core application will use standard PHP, PostgreSQL and Laravel interfaces. Infrastructure-dependent features will be optional, with documented fallbacks.

## Technology version policy
- Select the latest stable, non-preview releases at scaffold time and refresh patch versions before each release.
- Backend baseline: Laravel 13 latest stable patch. Laravel 13 supports PHP 8.3–8.6.
- PHP target: latest security-patched PHP 8.6 where available. On Hostinger, use the newest supported PHP release that is at least 8.3; run CI against PHP 8.6 as the forward-compatibility target.
- Frontend baseline: latest stable Vue 3, Inertia.js 3 adapters compatible with Laravel 13 and Vue 3, latest stable TypeScript release supported by vue-tsc (currently TypeScript 5.9.x; TypeScript 7 is deferred until Vue SFC tooling supports it), Vite 8 stable, Tailwind CSS 4 stable.
- Build runtime: Node.js 26 LTS in CI/build environment. Node.js is not required on the production shared host.
- Database: newest generally available PostgreSQL major supported by the chosen provider. PostgreSQL 19 is the current upstream major; verify Supabase's selectable project versions before creating the project.
- Do not use alpha, beta, release-candidate, nightly or canary releases in the production dependency graph.
- Commit composer.lock and package-lock.json; use reproducible, audited dependency installs. Pin framework major versions and use compatible semver ranges for patch updates.

## Portability rules
- Use the selected Laravel-supported PHP version and extensions.
- Use PostgreSQL as the primary database. Do not silently substitute another production database.
- Use Laravel's standard cache, queue, filesystem, mail, session and logging interfaces; isolate provider-specific SDKs behind adapters.
- Credentials belong in environment configuration, never source control.
- Support Apache with correct rewrite rules and Nginx/PHP-FPM on VPS/cloud.
- The web document root must point to Laravel's public directory. Never expose .env, storage, vendor, source files or private uploads.
- Build frontend assets in CI or a build environment and deploy compiled assets. Production hosting should not need Node.js at runtime.
- Use database queue as a fallback; Redis queues and persistent workers are optional enhancements.
- Use cron-triggered Laravel Scheduler where available. Do not assume a shared host runs persistent processes.
- Realtime/WebSockets must be optional; core workflows must work without them.
- Do not require Docker in production. It may be used for reproducible development.
- Use provider-neutral SMTP and Laravel filesystem abstractions.
- Use Laravel's native PostgreSQL driver. Supabase is an initial managed PostgreSQL provider, not a mandatory application dependency.

## Hosting profiles
### A. Shared hosting — initial Hostinger test target
- Apache and the provider's supported PHP runtime.
- Laravel application connects to an external PostgreSQL service because Hostinger shared/Web/Cloud plans do not provide PostgreSQL locally.
- Initial development database provider: Supabase PostgreSQL, using its shared pooler in Session mode (IPv4-compatible, port 5432) and SSL.
- Database-backed queues and file/database cache for basic testing.
- Cron-triggered scheduler if the plan provides cron.
- Prebuilt frontend assets; no Node.js runtime requirement.
- No mandatory Horizon, Redis, Reverb, Docker or persistent workers.
- Local private storage only for non-sensitive test documents; verify isolation and backups.

**Hostinger-specific constraint:** Hostinger documents Laravel as supported on Web and Cloud hosting, but PostgreSQL and Redis are supported only on VPS Hosting. Its Web and Cloud plans use MariaDB/MySQL rather than PostgreSQL. Therefore, a Hostinger shared/Web/Cloud test deployment must connect securely to an external PostgreSQL service; Supabase is the selected initial test provider. Alternatively, use a Hostinger VPS for both Laravel and PostgreSQL. Do not switch this project's production database to MySQL just to fit a shared plan.

Shared hosting is suitable for development, demos and low-volume validation only if the plan meets the minimum requirements. Supabase Free is for disposable testing only, not live investor or financial data.

### B. VPS or dedicated server
- Nginx or Apache with PHP-FPM.
- PostgreSQL locally or managed PostgreSQL.
- Optional Redis and persistent queue workers; Horizon for Redis queues when appropriate.
- Optional Reverb for authorized realtime features.
- Private S3-compatible storage recommended for investor documents.
- Automated backups, monitoring, firewall and least-privilege service accounts.

### C. Managed cloud
- Deploy the same Laravel application artifact to a PHP runtime or container service.
- Use managed PostgreSQL, optional managed Redis and private object storage.
- Run queue workers and scheduled tasks using the platform's supported facilities.
- Keep secrets in platform secret storage and isolate vendor-specific services behind adapters.

## Capability matrix
| Capability | Shared hosting fallback | VPS/cloud option |
|---|---|---|
| Web | Apache + PHP | Nginx/Apache + PHP-FPM or container |
| Database | External PostgreSQL (Supabase initially) | Managed or self-hosted PostgreSQL |
| Queue | Database queue, cron worker if practical | Redis queue + persistent workers |
| Cache | File/database cache | Redis |
| Scheduler | Provider cron | System cron/platform scheduler |
| Realtime | Polling/refresh | Optional Reverb/WebSockets |
| Files | Protected private local disk for test only | Private object storage recommended |
| Frontend build | Build before deployment | CI or image pipeline |
| Monitoring | Application/provider logs | Centralized logs, metrics and alerts |

## Hostinger validation checklist
Before deploying, verify:
1. PHP 8.3+ is available for the website and CLI. Prefer the latest security-patched PHP version offered by Hostinger.
2. Required PHP extensions are available, especially pdo_pgsql, OpenSSL, cURL, mbstring, DOM/XML, fileinfo and tokenizer.
3. Outbound TCP access to the Supabase Session pooler on port 5432 is allowed.
4. SSH and Composer deployment are available, or a tested artifact deployment process exists.
5. Cron is available for scheduled tasks.
6. The domain document root can safely target Laravel's public directory, or a hosting-specific layout can protect all non-public files.
7. Upload limits, execution time, memory, storage and SSL meet test requirements.
8. The Supabase database project is in a suitable region and offers the selected stable PostgreSQL major version.

Never place the entire Laravel project inside a publicly served directory with only an assumed rewrite rule. Laravel's public directory must be the only web entry point.

## Production recommendation
A VPS or managed PHP application platform with managed PostgreSQL, private object storage, backups, monitoring and reliable queue workers is the likely minimum sensible production profile for this financial platform. Shared hosting plus Supabase Free is a development/testing arrangement only, not an acceptable production profile for live funds or sensitive investor records.

See [Hostinger + Supabase test deployment](../deployment/hostinger-supabase.md) for the concrete connection and validation procedure.
