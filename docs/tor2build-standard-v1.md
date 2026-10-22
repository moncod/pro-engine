# TOR2Build Standard v1 handover

## Verified default

New projects default to `business-web-laravel-vue-pg@1.0.0` with
`tor2build-standard@1.0.0`. Existing approved snapshots retain their exact preset and
profile bindings; they are not migrated automatically.

The verified synthetic application revision is
`sha256:004c3d1d53ba208dc9150c7a046802ba716d6fc103da9ad045a1f829ace8b8d2`.
Validation run `01a15a32-109e-7076-8650-7108e2a5b856` deterministically rendered 94 files (745,808 bytes). The portable
source ZIP is `sha256:2352543134a0c4968bf5d466012fe0b5fa076882922a7f3ca7f14738fcb97d80`.

## Supported capability boundary

| Capability                                                                                               | Profile state | Release meaning                                                                                                                                                       |
| -------------------------------------------------------------------------------------------------------- | ------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Web application                                                                                          | supported     | Laravel 13 modular monolith, Inertia, Vue 3, TypeScript, PostgreSQL, Redis, EN/KM, API contract, MFA, audit, Docker, and CI assets                                    |
| Reports and document exports                                                                             | validating    | Control-plane handover documents pass visual QA; generated-application report totals, filters, queues, and spreadsheet protections still need representative evidence |
| Monetary operations                                                                                      | validating    | Required monetary TORs are blocked until a separately verified profile supplies decimal and policy evidence                                                           |
| Flutter, accounting/ledger, savings/lending, LIG tenancy, offline sync, GIS, advanced search, file/media | unsupported   | A required TOR capability is surfaced as blocked/unsupported and cannot be approved as enabled under v1                                                               |

Representative fixtures cover general web plus blocked small-POS, LIG
savings/lending/ledger, mobile/offline, and GIS/search scenarios. The blocked fixtures
prove required capabilities are not relabelled as not applicable.

## Locked generated stack

- PHP 8.4.1, Laravel 13.37.0, PostgreSQL 17.6, and Redis 8.2.
- Node 24.11.0, Vue 3.5.44, TypeScript 5.9.3, Vite 8.3.4, and Vitest 5.0.5.
- Exact Composer and npm dependency graphs are committed in the generated template
  lockfiles. Dockerfiles and Compose use the selected runtime lines.

## Executed evidence

- Clean Docker build installed locked dependencies and built the frontend.
- Fresh PostgreSQL migration and representative seed passed.
- Generated backend: 11 tests / 80 assertions, Pint, and PHPStan passed. Tests include
  privileged TOTP enrollment/challenge, encrypted recovery codes, single-use recovery,
  replay rejection, and audit behavior.
- Generated frontend: TypeScript check, 1 test, and production build passed.
- Exact production Composer and complete npm locks passed advisory checks with zero known
  vulnerabilities; the generated inventory records every locked package and its declared license.
- The exact clean source export started behind Nginx on an internal Docker network;
  PostgreSQL/Redis service traffic worked, while public and metadata egress were blocked.
- Horizon supervised bounded Redis workers, the scheduler registered Horizon/Pulse
  maintenance, Pulse persisted useful request metrics in PostgreSQL, protected dashboard
  authorization passed, and the Inertia login response passed.
- English and Khmer DOCX/PDF outputs were regenerated for the exact artifact revision;
  all three pages per language were visually inspected without clipping, overlap,
  defective page breaks, or missing-glyph boxes.
- Control plane: `composer ci:check` passed 185 tests / 1,084 assertions; the full
  PostgreSQL suite passed 173 tests / 1,003 assertions.

Machine-readable and reviewable evidence lives beside the preset in `p10-evidence.json`
and `p10-conformance-report.{json,md}`. Preset verification does not certify a particular
customer application; every generated run produces its own artifact-bound conformance
report and must pass its applicable gates.

## Maintenance and upgrade procedure

1. Never edit `1.0.0` to introduce dependency or behavioral upgrades after release.
   Copy it to a new semantic profile/preset version.
2. Update the profile capability matrix, exact toolchain selections, templates, locks,
   migrations, fixtures, documentation, and deviations together.
3. Keep the new lifecycle at `draft` or `validating`; use only the default-off,
   allowlisted synthetic validation command.
4. Run clean locked installs, PostgreSQL migration/seed, backend and frontend checks,
   isolated startup/egress checks, portable ZIP reinstall, MFA/security tests, and visual
   EN/KM document QA against one exact tree hash.
5. Record every gate and limitation in conformance evidence. Promote to `supported` and
   change the default only when all required gates pass.
6. Do not rewrite approved snapshots or applied migrations. Regeneration uses BASE,
   CURRENT, and CANDIDATE trees; verify the merged result and use forward migrations.

Production deployment remains separate from profile support. It still requires an
authorized target, production secrets, hostname/TLS, private object storage and restore
drill, monitoring/alerts, staging smoke, and production approval.
