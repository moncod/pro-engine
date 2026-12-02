# Generation operations runbook

## Safety boundary

Ordinary generation defaults to the verified
`business-web-laravel-vue-pg@1.0.0` / `tor2build-standard@1.0.0` profile. Its P10 evidence is recorded in
`packages/presets/business-web/versions/1.0.0/p10-evidence.json`. The maintainer path remains default-off
and restricted to configured user IDs. Generated dependencies, commands, and applications
must continue to execute only in the P10 worker.

An allowlisted maintainer can still produce the bounded synthetic tree without executing it:

```text
php artisan preset:render-fixture --actor=<USER_ID> \
  --preset=business-web-laravel-vue-pg --preset-version=1.0.0 \
  --fixture=general-web-approved
```

This command records `rendered_not_executed`; it is not promotion evidence by itself.
Version 1.0.0 was promoted only after isolated start, MFA, bilingual document inspection,
operational monitoring, and independent source-export reinstall passed against artifact revision
`004c3d1d…8b8d2`.
The legacy 0.1.2 binding remains registered so existing approved projects are not migrated.

Required trusted settings are `CODING_AGENT_PROVIDER`, `OPENAI_AUTH_MODE`,
`OPENAI_CODING_MODEL`, `BUILD_WORKER_URL`, `BUILD_WORKER_TOKEN`, and
`SANDBOX_PROVIDER`. Local development uses `local_docker`, `LOCAL_DOCKER_IMAGE`, and
`LOCAL_DOCKER_DEPENDENCY_NETWORK`; E2B credentials are required only when the optional
`e2b` provider is selected. In `auto` mode, an eligible user may authorize ChatGPT plan usage through
Settings; `OPENAI_API_KEY` is only an optional fallback. In `chatgpt` mode, each initiating
user must have an active connection and at least one returned catalog model. The catalog is
not an entitlement check; a completed inference is the authority for access to a selected
model on that request. Automatic mode applies the application's configured preference order
to the current catalog; manual mode pins the selected catalog model. If that manual model disappears, requests use
the automatic fallback while the preserved choice and warning remain visible. Never place tokens,
API keys, or these settings in
the generated tree or worker subprocess environment. The deterministic mock is permitted
only in automated tests.

For ChatGPT Plus/Pro coding, select `CODING_AGENT_PROVIDER=codex-app-server`. The Codex
CLI must support `codex app-server --listen stdio://`; configure its location with
`CODEX_APP_SERVER_BINARY`. The adapter initializes JSON-RPC, starts or resumes the
attempt-scoped durable thread, starts a schema-constrained turn, and accepts output only
after `turn/completed` reports `completed`. Each call launches a fresh child process, so a
refreshed OAuth token is supplied through `ACCESS_TOKEN` before `thread/resume`. Tokens are
never written to Codex config or command arguments. The private Codex home contains thread
history and must follow the same access and retention controls as source artifacts.

The integration is based on OpenAI's public Sign in with ChatGPT and Codex app-server
documentation. It is currently subject to the documented preview limitations. Recheck
https://developers.openai.com/siwc/token-sharing-open-source and its Codex app-server and
preview-limitations pages before each release instead of assuming the OAuth scopes, protocol,
supported fields, or plan eligibility are stable.

The app-server has an empty private working directory, read-only sandbox policy, no approval
path, and instructions forbidding its internal tools. Its structured requests still pass
through TOR2Build's path/command allowlist and execute only in the selected build worker.
Use `CODING_AGENT_PROVIDER=openai` as the explicit direct Responses API fallback; use
`OPENAI_AUTH_MODE=api_key` only when API-key billing is intended.

## Queue and recovery

Run a normal Laravel queue worker and scheduler. The scheduler invokes:

```text
php artisan generation:recover --limit=25
```

The command claims due `generation_dispatches` rows under a database lock and publishes
the task job. It also recovers `queued` or `processing` rows whose heartbeat is older than
20 minutes. A duplicate job exits if the dispatch is completed/cancelled or another fresh
delivery is processing it. Completed task/artifact publication is guarded by the active
attempt ID and lease.

Inspect `generation_runs`, `generation_tasks`, `generation_attempts`,
`generation_dispatches`, and `generation_artifacts` together. A run in `waiting` after a
transient provider failure has consumed either measured usage or the full task token
budget when usage is unknown. Do not edit usage counters to force a retry. Resolve the
underlying outage and let the pending dispatch become due.

## Cancellation and partial export

Cancellation marks unfinished tasks, attempts, and dispatches cancelled and clears
reservations. A stale callback or expired lease cannot publish completion. Private source
artifacts may be downloaded only after current membership and project scope checks.
An archive remains `partial_incomplete` until its own run completes the verification task;
the preset-level P10 evidence does not automatically verify a newly generated tree.

## Failure recovery

- `permanent_task_failure`: inspect the redacted attempt evidence and correct planner,
  preset, or worker behavior before creating a newly authorized run.
- `transient_task_failure`: verify provider/worker health; recovery will create a new
  attempt without overwriting the old one.
- Stuck dispatch: confirm its heartbeat age and cancellation state, then run the recovery
  command. Do not manually set a completed artifact to verified.
- Removed membership: execution intentionally fails its current authorization recheck;
  restore access only through the normal membership approval path.
- Failed verification: TOR2Build supplies the redacted command failures and unchanged
  acceptance criteria to at most two repair tasks. Each is followed by the full trusted
  verification sequence. The loop cannot delete tests, loosen permissions, remove
  requirements, change PostgreSQL, or suppress commands.

## Sandbox cleanup

Cancellation calls the worker destroy endpoint and deletes its durable run mapping after
the selected provider confirms the sandbox kill. The provider also enforces the run lifetime. After an adapter
restart, the worker reloads only sandbox ID, attempt ID, lease hash, deadline, and output
cap from its protected state volume; no raw lease or provider key is stored.

To inspect local adapter health use `docker compose ps build-worker` and the unauthenticated
`/health/live` endpoint. Stop the local adapter with `docker compose stop build-worker`.
Never manually reuse a sandbox for another run. A lost sandbox produces a failed/waiting
attempt and must be retried through the durable generation workflow.

## Source export and re-import

Every export is a new private artifact with its own sequence, SHA-256, exact run/spec/base
hashes, selected document hashes, and `verified` or `incomplete` completeness. Downloads
are authorized server streams with immediate membership rechecks; already downloaded
files cannot be remotely revoked. Before the live P10 gate, exports remain incomplete and
all runtime checks remain NOT RUN.

Re-import accepts ZIP only, at most 50 MB compressed, 20,000 entries, and 250 MB expanded.
It rejects absolute/traversal paths, symlinks, `.env`, dependency caches, logs, Git data,
and nested archives. A bounded DOCX under `documents/en` or `documents/km` is accepted as
an inert regular file for later format-specific processing. The manifest is never
authorization: the server verifies current membership and the referenced baseline export.
Accepted archives remain `accepted_pending_merge` until P12 performs a three-way merge.

## Regeneration review

Regeneration binds immutable BASE (known export), CURRENT (validated re-import), and
CANDIDATE (target snapshot/preset render) by server-side IDs and tree hashes. Missing or
cross-project inputs fail. Non-overlapping edits merge automatically; additions on both
sides, edits against deletion, overlapping edits, and binary changes require review.
Renames are conservatively represented as deletion plus addition unless separately
resolved.

Every conflict resolution includes the original comparison hash. A stale browser or
changed input cannot publish. Custom text is bounded, UTF-8, and secret-scanned. Inputs
and earlier exports remain retrievable. The resulting merged ZIP is incomplete until the
isolated worker verifies that exact merged tree hash; candidate-only checks never satisfy
this gate. Schema changes must add migrations. Destructive migration or data conversion
requires a separately reviewed backup/restore plan and explicit authorization.

The adapter, read-only sandbox root, writable ephemeral workspace/home/tmp mounts,
canonical-path/symlink checks, egress policy, per-run PostgreSQL definition,
fixed verification sequence, cleanup, restart recovery, and bounded repair workflow are
implemented. The complete v1 preset passed install, migrate/seed, backend tests, frontend
typecheck/tests/build, MFA, portable reinstall, document QA, and post-install network isolation on 2026-10-20 UTC. Any template or
lockfile change invalidates that evidence and requires a new P10 run before release.
