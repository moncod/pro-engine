# {{PROJECT_NAME}} handover

Status: generated baseline documentation. Sections marked **Not executed** require deployment-owner evidence before production approval.

## Scope and acceptance

The application provides session-authenticated English/Khmer asset registration, province-scoped authorization, asset creation/editing, filtering, pagination, a versioned JSON API, and security audit events. Acceptance is covered by `backend/tests/Feature`; the approved requirement identifiers and configuration are preserved in `generation-manifest.json`.

## Architecture and module boundary

Laravel 13 is a modular monolith. Web and `/api/v1` controllers call the same actions under `app/Domain/Assets`. Form Requests validate input, Policies enforce record scope, PostgreSQL owns durable state, and Inertia renders Vue 3/TypeScript pages. The browser does not duplicate authorization or business rules.

## ERD and data dictionary

- `provinces`: UUID primary key, unique `code`, display `name`.
- `users`: UUID primary key, optional restricted province, unique email, hashed password, active flag.
- `assets`: UUID primary key, required province FK, globally unique asset code, name, optional description/acquisition date.
- Permission, role, activity, token, session, cache, queue and migration tables support platform behavior.

`provinces 1—* users` and `provinces 1—* assets`. Foreign keys prevent deletion that would orphan scoped records.

## API and collection

The OpenAPI 3 contract is `backend/openapi.json`. A runnable Bruno collection is under `bruno/`. API paths are versioned under `/api/v1`; authentication uses a stateful session or an applicable Sanctum bearer token. Never place a production token in the collection files.

## Local deployment

1. Copy `.env.example` to `.env`, replace the database password, and generate `APP_KEY` with `docker compose run --rm app php artisan key:generate --show`; paste the returned value into `.env`.
2. Run `docker compose build`.
3. Run `docker compose up -d postgres redis app web horizon pulse scheduler`.
4. Run `docker compose exec app php artisan migrate --force` and provision named users; synthetic seed credentials are development-only.
5. Open `http://localhost:8080`.

Horizon supervises Redis queues, Pulse records PostgreSQL-backed operational metrics, and the scheduler captures Horizon snapshots and applies retention. The `/horizon` and `/pulse` dashboards require an active authenticated user with `operations.view` permission and completed privileged-role MFA.

For production, terminate TLS before Nginx, set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, use managed secrets, restrict network access to PostgreSQL/Redis, and run migrations as an explicit release step. **Not executed:** production deployment, TLS/DNS, external monitoring, object storage and signed acceptance.

## Administration and user guide

Administrators assign least-privilege roles and provinces. Deactivate accounts instead of deleting audit identity. Users sign in, switch English/Khmer from the header, search assets, and create or edit records only within their permitted scope. A direct cross-province identifier is returned as not found.

## Backup, restore and disaster recovery

Back up PostgreSQL with an encrypted `pg_dump` under deployment-owner key control. Record the application revision, migration level and required secrets beside—but not inside—the encrypted backup. Restore into an isolated PostgreSQL instance, run integrity checks and the acceptance tests, then reconcile record counts before cutover. Define retention, RPO and RTO with the owner. **Not executed:** production backup and restore drill.

## Security review

Implemented controls include encrypted server sessions, CSRF protection, hashed passwords, active-account checks, policies, bounded paging, rate limits, CSP/security headers, audit events with hashed login identifiers, secret-free templates, and TOTP MFA for privileged roles. MFA enrollment stores its secret encrypted, requires a valid six-digit confirmation, issues eight one-time recovery codes as hashes, and challenges every later login. Infrastructure encryption, vulnerability remediation decisions, authenticator-device policy, and external penetration testing still require deployment evidence.

## Migration and test report

Database migrations are forward-only after release. `migrate:fresh` is permitted only for disposable validation data. The isolated profile gate must record locked installs, PostgreSQL migration/seed, backend tests, Pint, PHPStan, frontend typecheck/tests/build, authenticated HTTP behavior and independent source-export reinstall. This file describes required evidence; it is not itself proof that those commands passed.
