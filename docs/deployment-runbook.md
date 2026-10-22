# Deployment and recovery runbook

Status: locally verified release candidate only. Its API, document-worker, and build-worker images
are bound to the same recorded source digest but are unpublished and not production-authorized. No provider, account, hostname, staging environment,
production authorization, DNS authorization, or paid infrastructure is present in this
session. The chosen target is therefore a provider-neutral OCI/container deployment with
managed PostgreSQL 17, managed Redis, and private S3-compatible object storage. This is a
portable target description, not evidence of a deployment.

## Release topology

`deploy/api/Dockerfile` produces one locked Laravel 13 + compiled Vue image. The `app`
process serves the same-origin UI, `/api`, `/sanctum`, and auth routes through Nginx and
PHP-FPM. Separate processes from the same digest run `queue:work` and `schedule:work`.
The Python document worker and Node build worker retain authenticated JSON HTTP contracts;
no PHP-serialized job crosses a service boundary. PostgreSQL, Redis, and object storage
must be private. The application host has no Docker socket. Only the build worker has E2B
credentials, and the E2B sandbox receives neither OpenAI nor control-plane credentials.

TLS terminates at an authorized load balancer. Set `TRUSTED_PROXIES` to its exact CIDRs,
`APP_URL` to the HTTPS builder origin, and `SANCTUM_STATEFUL_DOMAINS` to the exact host.
Leave `SESSION_DOMAIN` empty for host-only cookies. Same-origin needs an empty CORS origin
list. A preview must use a different registrable domain, separate credentials and data,
and an enforced expiry; no preview service is enabled until the live P10 gate passes.

Laravel's current deployment guidance requires production debug off, cached configuration,
and reload of long-running services after release. Its queue guidance confirms workers are
long-lived and must restart gracefully. Sanctum requires SPA/API hosts to share a top-level
domain for cookie authentication. References: [Laravel deployment](https://laravel.com/framework/docs/deployment),
[queues](https://laravel.com/framework/docs/13.x/queues), [Sanctum](https://laravel.com/framework/docs/12.x/sanctum),
and [private/S3 storage](https://laravel.com/framework/docs/filesystem).

## Build and configuration

Build all images from the repository root and publish by digest only:

```sh
SOURCE_DIGEST=sha256:$(php deploy/scripts/source-digest.php | php -r '$v=json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR); echo $v["digest"];')
docker build --build-arg SOURCE_DIGEST="$SOURCE_DIGEST" -f deploy/api/Dockerfile -t tor2build-api:rc2 .
docker build --build-arg SOURCE_DIGEST="$SOURCE_DIGEST" -t tor2build-document-worker:rc2 services/document-worker
docker build --build-arg SOURCE_DIGEST="$SOURCE_DIGEST" -t tor2build-build-worker:rc2 services/build-worker
```

Before building, run `php deploy/scripts/source-digest.php` and record its output in the
release manifest. Pass it as `--build-arg SOURCE_DIGEST=sha256:<digest>` so every final image
exposes the same value through its `org.opencontainers.image.revision` label. Run the source
command again from the unchanged workspace after all images are built. Both measurements
and every OCI label must match, and each image ID/digest must be recorded against that exact source.
The script excludes secrets, dependencies, runtime storage, generated build output, and
non-runtime documentation, while hashing every remaining deployment path, executable mode,
and file-content hash. Release documentation records the result but cannot recursively form
part of the digest it records.
An earlier image without a matching recorded source digest is historical evidence only and
must not be deployed as the current working tree.

Inject secrets using the selected platform's secret store into the `_FILE` paths declared
in `deploy/compose.release.yaml`; never bake or commit them. Identities must be separate and
narrow: app database owner is not used at runtime; backup has read/list only; object access
is limited to the private prefix; document and build worker tokens differ; E2B belongs only
to build-worker; OpenAI belongs only to trusted orchestration. Rotate worker tokens as a
coordinated rolling release.

The release image never migrates automatically. Review `php artisan migrate --pretend`,
take and verify a backup, then invoke `deploy/scripts/release.sh` against the exact digest.
Additive/nullable schema changes precede code that uses them; backfills are bounded jobs;
destructive drops occur only in a later release after old workers are gone. `php artisan
reload` asks long-running processes to exit gracefully, and the platform must replace them.
Wait for active generation leases or cancel them before rollout; old and new workers must
understand queued payloads for the whole rolling window.

Code rollback is safe only while database changes are backward-compatible. Never run
`migrate:rollback` automatically. For a destructive/incompatible migration, prefer a tested
forward fix; restore only under an incident decision that accepts the recovery point and
loss window. Tie every command to the image digest and backup manifest.

## Readiness and smoke

`/api/health/live` checks the process; `/api/health/ready` checks the database. The platform
must additionally probe Redis, private storage read/write/delete in a disposable prefix,
document-worker auth, build-worker auth, and E2B capacity. Run `deploy/scripts/smoke.sh`,
then record authenticated CSRF → login → scoped API → logout and the critical upload →
extract → clarify → approve → documents → generation → verification → export path. None of
these staging checks has run because there is no staging target or credential.

## Backup and restore

`deploy/scripts/backup.sh` creates a mode-0600 PostgreSQL custom dump, hashes it, and can
capture an authorized private-object manifest. Provider versioning/replication and lifecycle
must be configured after a provider is selected. `deploy/scripts/restore-drill.sh` accepts
only a lowercase isolated `tor2build_restore_drill_*` database and retains it for human inspection.
Verify row counts, foreign keys, tenant isolation, object hashes, and that the restore role
cannot access production. Proposed objectives until measured on the target: RPO 24 hours,
RTO 4 hours. Backup expiry is proposed at 35 days; external/provider deletion latency is
unknown until the provider contract is selected. A local synthetic PostgreSQL rehearsal passed
on 2026-10-19: three public tables, one migration, one tenant, one project, and zero orphaned
projects were restored; the dump hash was
`d06d0b97ca26619d4430a600906137b0ca200af6ddf5cc1de4a754adbb4c704a`. The isolated drill
databases and temporary dump were removed after verification. Object storage was not rehearsed.

## Remaining release action

Select and authorize the target, secret store, domain, TLS/load balancer, managed data
services, private bucket, alert destination, and E2B template. Then build/publish immutable
digests, run the target PostgreSQL and object-storage restore rehearsal, stage migrations, execute the smoke/UAT pack,
capture costs, and request the separate production/DNS authorization. Human UAT is owner-waived
and `NOT RUN`; the production approver must decide whether to require a new target-specific UAT
before publication.
