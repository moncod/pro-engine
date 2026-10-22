# TOR2Build implementation status

Updated: 2026-10-20 (Asia/Phnom_Penh)

## Current phase

P01–P15 implementation is substantially complete. The repository is a locally verified release
candidate, not a production deployment. The earlier `tor2build-rc1` image is superseded; the
current API, document-worker, and build-worker RC2 images all carry the same OCI revision label
bound to the deterministic deployment-source digest recorded in the release manifest. P10 generation, clean export, and the local isolated
preview runtime and final live regeneration now pass. Authenticated browser screenshots/download
also pass. Human Khmer/domain review and UAT were owner-waived on 2026-10-20 and remain honestly
recorded as `NOT RUN`. External object-storage restore, staging, production, and DNS remain
explicitly blocked or not run. P16 was optional and was not selected.

## Implemented

- Audited the existing Laravel 13 + Vue/Inertia starter without replacing it.
- Fixed MVP scope, support labels, logical architecture, state machines, data model,
  browser/worker/AI/sandbox/preview contracts, invalidation, budgets, and evidence rules.
- Recorded a compatible version plan and explicit deferred version selections.
- Installed and pinned Laravel Sanctum 4.3.3; enabled the stateful API middleware.
- Added request IDs, JSON liveness/readiness endpoints, and a common API error envelope.
- Added the first workspace/membership/project schema and tenant-scoped project API.
- New registrations atomically receive a workspace and Owner+Editor+Reviewer roles.
- Replaced the placeholder dashboard with a usable project list/create workflow.
- Added a contained PostgreSQL 17 and Redis 8 development Compose definition.
- Added Vue Router project-workspace navigation for source review, requirements,
  documents, generation, and settings with honest phase-specific empty states.
- Added English/Khmer stable-key translation infrastructure, OpenAPI 3.1 control API,
  worker JSON Schema, capability manifest, service boundaries, setup/check scripts,
  PostgreSQL test configuration, and PostgreSQL/Redis CI services.
- Restricted CORS to explicitly configured origins; the default is same-origin only.
- Added the P03 relational provenance schema, honest PDF/DOCX anchors, versioned
  requirements, source links, clarifications, decisions, immutable spec snapshots,
  artifact staleness, ProjectSpec v1 JSON Schema validation, canonical hashing, and
  authenticated editor/reviewer API paths.
- Added extraction-run records, append-only segment correction revisions, all core P03
  domain models/factories, and snapshot-bound traceability rows that retain the exact
  requirement revision, source segment, and source version.
- Added a working requirements editor/approval UI with stable codes, explicit origin,
  acceptance criteria, loading/error states, and honest missing-evidence traceability.
- Protected approved snapshots from ORM and raw database mutation using PostgreSQL and
  SQLite triggers; schema-invalid snapshots and unanswered approval blockers fail
  atomically.
- Centralized the explicit Owner/Editor/Reviewer/Viewer capability matrix. Owner is not
  an implicit super-role; workspace creators receive Owner+Editor+Reviewer explicitly.
- Added workspace selection, current-user workspace roles, membership administration,
  locked last-owner protection, and cross-workspace resource hiding.
- Replaced the project-settings placeholder with role-aware rename/description editing
  and exact-name, owner-only soft deletion. Project deletion cancels active work, revokes
  generated downloads, and removes private source/document/generation files.
- A disposable live mixed-language DOCX deletion drill exposed an invalid lookup of the
  nonexistent `generation_artifacts.project_id` column. Project deletion now resolves generation
  artifacts through the project's generation runs, marks them deleted, and removes their private
  files. A regression test covers the previously failing generated-project deletion path.
- Project deletion now stops every active or provisioning isolated preview before reporting
  success, then revokes its URL and access token transactionally. Preview publication also locks
  and rechecks current status, expiry, and the non-deleted project after worker provisioning; a
  simulated in-flight revocation proves the late worker result is stopped rather than republished.
  Failure handling can no longer overwrite an already stopped preview with `failed`.
- Added append-only audit events for membership, project, specification, and artifact
  actions with sensitive metadata keys excluded.
- Added a bilingual, cursor-paginated project activity timeline and durable in-app
  notifications for review requests and completed/failed document or application work.
  Notifications are deduplicated, recipient-scoped, role-aware, and deep-link to the relevant
  project section; authenticated Khmer browser interaction verified unread/read behavior.
- Added a bilingual project assistant for specification explanations, missing-information
  review, and reviewable wording proposals. Its model context is tenant-scoped and bounded for
  large TORs, selected requirements are prioritized, source quotes are revalidated against the
  supplied excerpts, and proposed wording only enters the existing revision form for explicit
  editor review and save. Automated provider-contract tests pass; no additional live model
  request was spent for this increment.
- Protected requirement and document drafts from accidental loss. Unsaved changes are visibly
  identified, Vue Router and Inertia navigation ask before discarding them, browser reload/close
  uses the native leave warning, document polling never replaces a dirty editor, and switching
  the interface language does not recreate the workspace editor. Authenticated Chrome verified
  the dirty-state message, retained textarea value, blocked navigation, and reload warning.
- Document progress is persisted by backend stage (5/15/25–50/55/80/100), normalizes legacy
  missing or explicit-zero operations to the greater of the status and stage minimum, and is
  refreshed only while work is active. The frontend independently enforces the same stage floor,
  so an out-of-order status response cannot flash zero while preparation, translation, rendering,
  or saving is already underway. Ready sets resolve to 100 percent. The complete document feature
  suite passes with 14 tests and 115 assertions after this invariant was added.
- Generation-run progress now distinguishes accepted, active, and completed work: queued work
  starts visibly at two percent, a running task contributes half a task, the numeric percentage
  is shown beside the run status, and 100 percent remains reserved for backend-confirmed
  completion. This removes the former zero-percent display while the first task was running.
- Fixed dashboard next-action deep links after authenticated browser review found that an Inertia
  navigation could update the URL to `#/generation` without notifying the already-running hash
  router, leaving Source Review visible. The project workspace now synchronizes a valid requested
  hash section when mounted; Dashboard → Generation was re-exercised successfully in Chrome.
- Removed the remaining project-workspace hydration mismatch at the 768-pixel breakpoint. Sidebar
  media-query and cookie preferences now apply only after a deterministic server/client first
  render, while the hash workspace waits until mount before rendering its routed section. A clean
  authenticated reload at 768 × 900 retained `#/documents` and produced no Vue hydration warning
  or error in the browser console.
- Completed the remaining Generation workspace localization for lifecycle, capability and support
  states, run/task/attempt status, usage-cost state, artifact state, and regeneration status.
  Authenticated Khmer Chrome review confirms these labels now render in Khmer while project names,
  stable technical identifiers, requirement codes, and source evidence remain unmodified.
- Reduced generation-run visual overload without hiding evidence. Each task is now a keyboard-
  focusable disclosure showing its localized name, attempt count, and status; completed history is
  collapsed, while active tasks and the failed task of a failed run open automatically. Dependencies,
  requirement IDs, and separately authorized lazy attempt logs remain available inside. Authenticated
  Chrome verified collapse/expand behavior and successful on-demand evidence loading.
- Bundled the OFL-licensed Noto Sans Khmer UI font with a Khmer Unicode range and swap loading,
  while retaining Instrument Sans for Latin text. Production build evidence contains the Khmer
  font asset and no unconditional font preloads, avoiding the prior unused-preload warnings.
  Authenticated Chrome reported the expected combined font stack, `document.fonts.check(...)`
  returned true for Khmer text, and the console contained no font warning.
- Separated presentation-only document edits from requirement-changing edits. Requirement changes
  now enter a bilingual review queue; accepting one creates and links a real requirement revision,
  while rejection records the editor, decision time, rationale, and an audit event.
- Captured authenticated Khmer dashboard evidence at exact 400 × 775 mobile, 768 × 900 tablet,
  and 1440 × 900 desktop logical viewports, plus the earlier document-workspace captures, in
  `docs/evidence/ux`. The historical tablet capture found that horizontally overflowing project tabs lost
  their fade/swipe cue at the old `md` breakpoint; the cue now remains visible until `lg`, where
  the content column is wide enough for the full navigation.
- Localized requirement type/provenance badges, readiness counts, AI run state, and cost state
  without translating or rewriting quoted TOR evidence.
- Added private artifact streaming with current membership/scope rechecks and no-store
  response headers; storage keys are not download authority.
- Added durable workspace-aware operation contexts and execution-time authorization
  rechecks that cancel queued work after membership removal.
- Added safe private PDF/DOCX upload validation, immutable source bytes/hashes, archive
  traversal/member/expanded-size defenses, server-generated storage keys, and bounded
  queued extraction with cancellation, retries, and publication-time state checks.
- Added the authenticated Python document worker pinned to PyMuPDF 1.28.2,
  python-docx 1.2.0, FastAPI 0.148.0, Pydantic 2.14.1, and Uvicorn 0.54.0. It preserves
  English/Khmer text, real PDF page/bounding-box anchors, DOCX paragraph/table/cell
  anchors, and structured tables without inventing DOCX page numbers.
- Added the source-review UI with upload progress, live states, PDF original preview,
  authorized original download, visible scan-only/correction-required messaging,
  append-only corrections, sanitized failures, cancellation, and retry.
- Completed a live authenticated mixed Khmer/English DOCX walkthrough using a visually verified
  one-page fixture with paragraphs and a table. Extraction became ready in 1.07 seconds and
  produced 28 segments; paragraph `4` and table `0` / row `2` / cell `1` anchors were retained,
  adversarial text remained inert content, a Khmer correction became append-only revision `1`,
  and the downloaded original exactly matched SHA-256 `223876081851419a47dc5b600b63fe60b07ab2cdbc8e678ba023f730532e3611`.
  Confirmed deletion removed the private original, returned 404 for its former download, hid the
  project, and left no disposable audit user or workspace.
- Added a tool-free AI extraction provider interface with a real OpenAI Responses API
  adapter and a visibly named deterministic mock. Structured output is revalidated;
  source IDs/quotes are checked and unsupported claims are quarantined.
- Added structure-preserving chunks, clause coverage, material clarifications,
  mandatory-stack conflicts, explicit reviewer deviations, usage/budget records,
  cancellation, bounded retries, idempotent publication, and unknown-cost honesty.
- Added separate document/code readiness, revision diffs, question/decision review, and
  stale draft-version approval protection. AI completion never approves a snapshot.
- Added seven versioned ProjectSpec document groups in English and Khmer with stable
  requirement IDs, exact source anchors, unresolved-question and translation-review
  disclosure, and explicit provisional labels where implementation/UAT evidence is absent.
- Added editable content versions, requirement-change proposals, stale-artifact
  invalidation, private authorized downloads, cancellable/retryable rendering jobs, and
  immutable manifests binding snapshot, content, template, source versions, and hashes.
- Added document content-version history and editor-only confirmed document-set deletion;
  deletion cancels rendering work, marks downloads deleted, and removes private artifacts.
- Added an explicit Source Overview generation-target review with the verified Laravel 13,
  Vue 3, PostgreSQL 17 preset, editable TOR constraints, visible unsupported capabilities,
  and server-side rejection of unsupported preset/version values.
- Added Markdown, DOCX, and PDF rendering with bundled OFL Noto Sans Khmer. PDF is
  deterministically converted from the same DOCX by LibreOffice, avoiding unsupported
  Khmer shaping claims and keeping the two paginated formats aligned.
- Generated approved document sets from the current live TOR in English (v2) and Khmer
  (v4), each as MD, DOCX, and PDF. Both DOCX packages validate, and all 34 exported PDF
  pages were rendered and visually inspected. Khmer shaping, margins, tables, consolidated
  traceability, warnings, and page numbers pass without clipping or overlap. The quoted TOR
  requirements remain in their original English and carry an explicit Khmer translation/domain
  review warning; the product does not misrepresent them as fully translated.
- Added `business-web-laravel-vue-pg@0.1.2` as a separate generated Laravel API, Vue
  TypeScript SPA, and PostgreSQL preset with genuine Composer/npm lockfiles, secret-free
  environment examples, OpenAPI 3.1 snapshot/approval binding, and license disclosure.
- Added the IAM-lite vertical slice: session authentication, explicit admin/staff roles,
  province-scoped asset authorization, CRUD/list/filter/pagination APIs, migrations,
  synthetic seed data, accessible list/detail/create/edit/login screens, Khmer labels,
  and acceptance tests for validation and direct cross-province access denial.
- Browser review exposed that the verified fixture UI still looked like raw HTML. Preset
  `business-web-laravel-vue-pg@0.1.2` now supplies a responsive bilingual application shell,
  clear hierarchy, cards, accessible focus, mobile forms, and honest loading/error states.
  Its cleaned 50-file tree `ee8bd727…` and archive `dd546541…` passed the complete nine-command
  P10 sequence in isolated Docker and were visually inspected at desktop and 400 × 775.
- Added deterministic structured rendering, safe identifier/relation/nullability/module
  validation, stable tree hashes, AI-task disclosure for unsupported domain logic, and
  rejection of path escapes, unsupported technologies, missing dependencies, and
  synthetic fixtures outside maintainer mode.
- Added an honest capability UI. Unsupported and `ai_task_required` choices are visible;
  ordinary generation is enabled after P10 verification passed.
- Added default-off, allowlisted maintainer fixture rendering with its own byte budget,
  private output tree, event log, and `rendered_not_executed` state. This path does not
  install dependencies, run migrations, execute tests, or build generated packages.
- Added immutable snapshot-bound generation manifests that freeze source/extraction
  versions, the approved OpenAPI digest, preset/template/lock hashes, provider/model,
  prompt version, budgets, and the exact restricted preset input.
- Added the ordered render-base, domain API, API client, screens, integration, and
  verification task graph. Every task records requirements, dependencies, input/output
  artifacts, path/tool allowlists, acceptance criteria, and step/time/token budgets.
- Added a real OpenAI Responses coding adapter with strict structured output and no
  direct model tools. Server-side mediation validates paths, patch size, tool names,
  command IDs, leases, cancellation, current workspace authority, and untrusted output.
- Added durable generation runs, tasks, attempts, artifacts, and dispatch outbox rows;
  the scheduled recovery command safely redelivers lost/stale work. Duplicate delivery,
  transient retries, stale callbacks, and unknown provider usage retain separate attempt
  evidence and cannot overwrite a completed artifact.
- Removed a measured generation-workspace bottleneck: run summaries no longer embed every
  redacted attempt log. Attempt evidence is fetched through a separately authorized lazy endpoint
  only when its disclosure is opened. On the live five-run project, the authenticated response fell
  from about 1,538 KB to 34,455 bytes (97.8% smaller); a selected attempt detail remained available
  with HTTP 200, and cross-project access is covered by the feature suite.
- Repaired live generation accounting so measured model input no longer incorrectly
  consumes the bounded model-output budget. Added editor retry for failed tasks, compact
  prior-attempt evidence, bounded corrective turns and retry budgets, plus specific
  budget/no-progress/usage-limit failure codes. A live TOR-derived domain API task
  completed after these fixes; the next API-client task was blocked before provider
  invocation by the configured workspace `model_tokens` usage limit.
- Added deterministic private base-source ZIP rendering, explicitly incomplete partial
  downloads, resource reservation/accounting, redacted logs, cancellation, and a Vue
  status view for real task/attempt states and artifacts. At that initial gate, live
  coding/build execution remained `not_run`; the later recorded P10 run promoted only
  the exact tree that passed the complete verification sequence.
- Added the trusted Node 24 build-worker with free local Docker and optional E2B providers.
  Local sandboxes are time-bounded containers with no network by default, dropped
  capabilities, CPU/memory/PID limits, per-run PostgreSQL 17, ephemeral application keys,
  scoped leases, output caps, and no control-plane or provider credentials.
- Added worker-side ZIP count/size/traversal/symlink defenses, canonical path checks,
  atomic writes, fixed command IDs, runtime-version checks, metadata/general egress
  probes, durable restart mapping, cancellation cleanup, and cross-run/attempt rejection.
- Added a non-model verification sequence for locked installs, fresh migrations, backend
  acceptance, frontend tests/typecheck/build, versions, and isolation. Failed verification
  preserves evidence and schedules at most two bounded repairs with original acceptance
  criteria; each repair is followed by the complete sequence.
- Added an escaped read-only source browser with safe archive entry validation, file
  hashes, exact snapshot/template context, requirement links, and real attempt logs.
- Added queued, expiring isolated previews for completed P10 runs. Local previews use a
  token-protected per-preview `*.preview.localhost:8201` origin, an internal no-egress Docker
  network, synthetic PostgreSQL data and encrypted synthetic credentials. The UI polls
  provisioning state and provides open/stop controls in English and Khmer; expiry/stop cleanup
  is idempotent even after the sandbox janitor removes a container.
- Added versioned private source exports with backend/web trees, genuine lockfiles,
  approved OpenAPI, setup/license/limitations files, optional snapshot-bound DOCX/PDF/MD
  documents, and a machine manifest. Exports exclude `.env`, secrets, caches, logs,
  provider metadata, original TOR bytes, links, traversal, and arbitrary nested archives.
- Added authenticated re-import intake for P12. It binds a server-authorized known export
  baseline, validates ZIP paths/links/count/expanded size, permits only bounded inert
  generated DOCX documents, and stores the archive as `accepted_pending_merge` without
  pretending that merge or verification has happened.
- Added immutable source/target snapshot impact analyses with stable requirement IDs,
  added/changed/removed sets, recorded trace links, explicit unknown-impact warnings,
  and conservative entity/API/screen/document/file/test review scope. Execution status
  remains separate from artifact freshness and stale reasons retain both snapshot IDs.
- Added genuine BASE/CURRENT/CANDIDATE tree hashing and merge. Unchanged sides advance,
  unrelated developer edits survive, compatible same-shape line edits combine, and
  add/add, modify/delete, overlapping, and binary changes become explicit conflicts.
- Added stale comparison hashes, reviewed current/candidate/delete/custom resolutions,
  secret checks, atomic merged artifact publication, retained immutable inputs, and a
  read-only three-column review UI. New merged output starts as `partial_incomplete` and
  `awaiting_verification`; candidate-only evidence cannot promote it.
- Added the complete browser-facing re-import flow: select a verified baseline export and
  candidate revision, upload the edited ZIP, review three-way conflicts, then queue isolated
  merged verification. Only all-green locked install/migrate/test/typecheck/build/network checks
  promote the merged artifact and make it the authoritative source for preview and export.
- Added the P13 deterministic, adversarial, and unsupported-input evaluation corpus, mocked
  workflow regression, explicit scoring report, and owner-waived human UAT pack. The live adapter
  gate remains blocked rather than being replaced with mock evidence.
- Added workspace/project usage reservations and reconciliation for model tokens, extraction,
  sandbox time, and storage; duplicate callbacks are idempotent while genuine retries remain
  separately accountable. Unknown usage conservatively consumes its reservation.
- Added tenant-scoped operations metrics, retention dry-run/execution, expired-download denial,
  audited tenant deletion requests with active-job blockers, request correlation, and safe
  recovery scheduling. Irreversible deletion still requires an authorized human approval.
- Added a non-root OCI release image, Nginx/PHP-FPM configuration, secret-file injection,
  provider-neutral release Compose contract, private S3-compatible storage support, migration/
  rollback/smoke/backup/restore scripts, deployment and operations runbooks, and handover guide.
- Built the current API release candidate from its recorded source digest, verified that the OCI
  revision label matches, exercised its real HTTP liveness endpoint, and completed a synthetic
  PostgreSQL backup/restore/FK drill. No image was published and no staging or production
  environment was changed.

## Checks actually run

| Check                                      | Result                                                                                                                                                  |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `php -v`                                   | PASS — PHP 8.4.25 (Herd)                                                                                                                                |
| `composer --version`                       | PASS — Composer 2.10.2                                                                                                                                  |
| `node --version` / `npm --version`         | PASS — Node 25.9.0 / npm 11.12.1                                                                                                                        |
| `python3 --version`                        | PASS — Python 3.14.6                                                                                                                                    |
| `docker --version`                         | PASS — Docker 29.4.0 client                                                                                                                             |
| `psql --version`                           | PASS — PostgreSQL client 17.10                                                                                                                          |
| `redis-server --version`                   | NOT AVAILABLE — use contained service                                                                                                                   |
| Repository Git status                      | NOT AVAILABLE — current directory is not a Git worktree                                                                                                 |
| `composer require laravel/sanctum`         | INSTALLED 4.3.3; Boost post-update hook exited 1                                                                                                        |
| `docker compose config --quiet`            | PASS                                                                                                                                                    |
| `docker info`                              | PASS — Docker daemon 29.4.0                                                                                                                             |
| `vendor/bin/pint --test`                   | PASS                                                                                                                                                    |
| `npm run check`                            | PASS — 89 formatted files, 66 linted files                                                                                                              |
| `npm run types:check`                      | PASS                                                                                                                                                    |
| `php artisan test`                         | PASS — 51 tests, 177 assertions                                                                                                                         |
| `npm run build`                            | PASS — optional Fontaine warning only                                                                                                                   |
| `npm audit --json`                         | PASS — 0 known vulnerabilities after Vite Plus 0.3.3                                                                                                    |
| `docker compose up -d`                     | PASS — PostgreSQL 17.6 and Redis 8.2 healthy                                                                                                            |
| PostgreSQL migrations                      | PASS — all migrations applied to isolated database                                                                                                      |
| `docker compose exec ... PING`             | PASS — Redis returned `PONG`                                                                                                                            |
| `composer test:pgsql`                      | PASS — 50 tests, 176 assertions on PostgreSQL                                                                                                           |
| `/api/health/live`                         | PASS — HTTP 200 with `X-Request-ID`                                                                                                                     |
| `/api/health/ready`                        | PASS — HTTP 200 against PostgreSQL                                                                                                                      |
| Latest `php artisan test`                  | PASS — 52 tests, 187 assertions                                                                                                                         |
| Latest `composer test:pgsql`               | PASS — 51 tests, 186 assertions                                                                                                                         |
| Concurrent requirement verifier            | PASS — 4 writers allocated FR-001 through FR-004                                                                                                        |
| Live Sanctum CSRF boundary                 | PASS — missing token 419; valid token reached 422 login                                                                                                 |
| Document worker `pytest`                   | PASS — 5 tests including bilingual MD/DOCX/PDF rendering                                                                                                |
| P05 focused Laravel suite                  | PASS — 5 tests, 26 assertions                                                                                                                           |
| P06 deterministic extraction               | PASS — citations, injection isolation, ambiguity/conflict gate                                                                                          |
| Latest full SQLite suite                   | PASS — 68 tests, 256 assertions                                                                                                                         |
| Latest PostgreSQL feature suite            | PASS — 67 tests, 255 assertions                                                                                                                         |
| `npm run check` / types                    | PASS — 93 formatted files; 68 linted; Vue types pass                                                                                                    |
| Latest full SQLite suite                   | PASS — 71 tests, 276 assertions                                                                                                                         |
| Latest PostgreSQL feature suite            | PASS — 70 tests, 275 assertions                                                                                                                         |
| Latest frontend check/types/build          | PASS — 95 formatted, 69 linted; types/build pass                                                                                                        |
| Current EN/KM DOCX/PDF visual QA           | PASS — valid DOCX; all 17 pages per PDF inspected                                                                                                       |
| P08 preset unit/feature checks             | PASS — 8 tests, 49 assertions                                                                                                                           |
| Preset backend PHP syntax                  | PASS — all 25 template PHP files                                                                                                                        |
| Preset Composer validation                 | PASS — strict; genuine 340 KiB lockfile                                                                                                                 |
| Preset npm lock consistency                | PASS — offline package-lock-only; genuine 128 KiB lockfile                                                                                              |
| Generated dependency install               | PASS — locked Composer and npm installs in isolated Docker                                                                                              |
| Generated PostgreSQL migrations            | PASS — fresh migration and seed                                                                                                                         |
| Generated backend acceptance tests         | PASS — 3 tests, 12 assertions                                                                                                                           |
| Generated frontend type/test/build         | PASS — typecheck, 2 tests, Vite 8 production build                                                                                                      |
| Latest full SQLite suite                   | PASS — 79 tests, 332 assertions                                                                                                                         |
| Latest PostgreSQL feature suite            | PASS — 74 tests, 292 assertions                                                                                                                         |
| Latest frontend check/types/build          | PASS — 110 formatted, 78 linted; types/build pass                                                                                                       |
| P09 focused planner/workflow suite         | PASS — 16 tests, 78 assertions                                                                                                                          |
| Latest full SQLite suite                   | PASS — 95 tests, 410 assertions                                                                                                                         |
| Latest PostgreSQL feature suite            | PASS — 88 tests, 364 assertions                                                                                                                         |
| Latest frontend check/types/build          | PASS — 110 formatted, 78 linted; types/build pass                                                                                                       |
| P09 live AI generation proof               | PASS — TOR-derived run completed through verified P10                                                                                                   |
| Build-worker TypeScript suite              | PASS — 6 tests; checkpoint/restart/scope/deadline/network/cancel                                                                                        |
| Build-worker container image               | PASS — Node 24.11.0 image built                                                                                                                         |
| Build-worker local HTTP boundary           | PASS — health 200 and authenticated lease-scoped operations                                                                                             |
| Latest full SQLite suite                   | PASS — 97 tests, 417 assertions                                                                                                                         |
| Latest PostgreSQL feature suite            | PASS — 90 tests, 371 assertions                                                                                                                         |
| Local Docker sandbox image                 | PASS — PHP/Node/Composer/PostgreSQL runtime built                                                                                                       |
| Local Docker sandbox smoke                 | PASS — create, prepare, versions, isolation, cancel                                                                                                     |
| Codex app-server OAuth protocol            | PASS — live initialize, thread start, process restart/resume                                                                                            |
| Restricted full P10 pipeline               | PASS — install, migrate/seed, backend/frontend tests/build                                                                                              |
| P11 source/export/import tests             | PASS — safe browsing, partial ZIP, scope, traversal rejection                                                                                           |
| Full application preview                   | PASS — isolated token-protected 15-minute per-preview origin; live CSRF/login/CRUD/persistence/delete/logout passed                                     |
| Clean portable export verification         | PASS — export v2 `9f39210efa…` provisioned fresh and passed login/dashboard/create/read/logout                                                          |
| P12 focused regeneration tests             | PASS — impact, manual edit, conflict, deletion, stale review                                                                                            |
| Latest full SQLite suite                   | PASS — 102 tests, 452 assertions                                                                                                                        |
| Latest PostgreSQL feature suite            | PASS — 95 tests, 406 assertions                                                                                                                         |
| Final MERGED tree verification             | PASS — merged `d858806a77…`; all 9 P10 commands, preview auth/logout, and verified export v3 passed                                                     |
| P13 evaluation corpus                      | PASS — deterministic/adversarial/unsupported fixtures                                                                                                   |
| Operations controls                        | PASS — limits, idempotency, scope, expiry, deletion blockers                                                                                            |
| Latest full SQLite suite                   | PASS — 110 tests, 495 assertions                                                                                                                        |
| Latest PostgreSQL feature suite            | PASS — 102 tests, 447 assertions                                                                                                                        |
| Latest frontend check/types/build          | PASS — 128 formatted; 83 linted; types/build pass                                                                                                       |
| Latest document-worker suite               | PASS — 5 tests with real LibreOffice PDF conversion                                                                                                     |
| Latest full SQLite suite                   | PASS — 167 tests, 972 assertions                                                                                                                        |
| Latest PostgreSQL feature suite            | PASS — 136 tests, 701 assertions on PostgreSQL 17                                                                                                       |
| Latest frontend check/types/build          | PASS — 145 formatted files, 93 linted files, Vue types and production build pass                                                                        |
| PHPStan full application analysis          | PASS — 0 findings at level 7, reduced from 245 without ignores or a baseline                                                                            |
| Current control-plane regression           | PASS — 185 tests / 1,084 assertions; PostgreSQL 173 / 1,003; PHPStan level 7/0; frontend checks/types pass                                              |
| Generation summary payload                 | PASS — authenticated live response 34,455 bytes, down from about 1,538 KB; logs load per attempt                                                        |
| Preset v0.1.2 configuration + isolated P10 | PASS — approved UI settings persisted/exported; cleaned tree `ee8bd727…`, archive `dd546541…`, all 9 commands                                           |
| Authenticated product ZIP download         | PASS — downloaded v3 was 108,999 bytes and matched full SHA-256 `395e13afdbe6…`                                                                         |
| Latest build-worker suite                  | PASS — 7 tests; restart, preview, checkpoint, traversal/lease, egress, cancel, scope/deadline                                                           |
| Release OCI image bundle                   | PASS — API `f1b6ef01e2b9…`, document worker `7e1a87114996…`, and build worker `d44382eaf9ad…`; every OCI revision matches source digest `365784e917d2…` |
| Release-container liveness                 | PASS — all three final RC2 containers returned HTTP 200 and `{"status":"ok"}`; API request ID `8fb91d75…`                                               |
| PostgreSQL restore drill                   | PASS — 3 tables, 1 migration, 0 orphan projects                                                                                                         |
| Private object restore drill               | NOT RUN — target object provider not selected                                                                                                           |
| Staging / human UAT / production           | NOT RUN — external target and approvals unavailable                                                                                                     |

The default fast suite uses isolated in-memory SQLite, while the separate PostgreSQL
feature suite is authoritative for database-specific acceptance. Official version
sources were reviewed on 2026-10-19 and are linked in `docs/version-matrix.md`.

## Blockers and limitations

- The ChatGPT OAuth/PKCE integration, encrypted rotating credentials, account model
  discovery, streamed extraction/generation contract, revocation, and quota/permission
  handling are covered by automated tests. The connected account passed live extraction,
  direct generation, refresh, and Codex app-server start/restart/resume checks.
  `OPENAI_API_KEY` is not needed by the selected Codex coding provider.
- Contextual-assistant contract, grounding, metering, and UI checks pass locally. A separate
  live assistant request remains intentionally not run: it would send bounded TOR/project
  evidence to ChatGPT and consume plan quota, so it requires explicit authorization for that
  disclosure and request before reviewer usefulness can be assessed.
- Free local Docker sandbox provisioning is verified. Its dependency-install network is
  broader than the E2B hostname allowlist and is intended for trusted local development,
  not as the production isolation boundary.
- Redis is not installed on the host; the verified contained service is the supported
  development path.
- The runtime and feature suites pass, and the full PHPStan level-7 analysis now reports zero
  findings, reduced from 245 without ignores or a baseline. The repair added runtime shape checks
  for stored JSON/configuration, typed Eloquent attributes and relationships, safe fixture/schema
  reads, correct model query narrowing, and config-cache-safe trusted-proxy configuration. A fresh
  config cache boot, the 167-test/972-assertion suite, frontend formatting/lint/types, and production
  build all pass after these changes.
- Authentication/settings retain the preserved Inertia starter. Project workspace
  sections use Vue Router; a fully separate SPA package remains a physical-layout task.
- OCR is not implemented. Scan-only pages are returned as `correction_required` with
  `ocr_used: false`; the worker does not pretend they were read.
- PDF extraction is block-based and table detection can be ambiguous. DOCX pagination
  is intentionally absent because layout pages do not exist in the source package.
- The current Khmer document set localizes document structure and disclosures, but quoted
  TOR requirement statements remain in the source English. Complete semantic translation
  still requires a Khmer/domain reviewer or restored model-token capacity.
- The current worker call is a bounded 45-second synchronous lease. Long-running OCR
  or rendering requires a heartbeat/result protocol before it can be enabled.
- Worker tests exercise generated real digital PDF/DOCX bytes and Khmer/table content;
  a manual browser walkthrough with externally authored production TOR files has not
  yet been recorded and is not claimed.
- E2B SDK 2.53.1 remains an optional adapter; no E2B account or key is required for the
  selected local Docker workflow.
- The P08 preset is `verified`. P10 evidence records the exact tree/archive hashes,
  environment versions, isolated dependency installs, migrations, tests, build, and restored
  deny-all network state in `packages/presets/business-web/p10-evidence.json`.
- P09's provider loop, authenticated build-worker client, and local sandbox endpoint are
  implemented. Live OAuth generation run `01a15792-cb9f-713a-81ad-ae30f2ed71bc` completed all
  coding stages and final P10 verification. The final repaired checkpoint SHA-256 is
  `3dd77d9607…`; it adds the missing database cache tables uncovered by live login/rate-limit testing.
  Scoped deletion removed conflicting fixture files, and reviewed authentication fixes preserved
  401/403/logout semantics. Verified export v2 `01a157d8-5790-72b6-be70-94b5e4c25566`
  (`9f39210efa…`) independently provisioned from its exact bytes and passed frontend, CSRF,
  login, dashboard, project create/read, and logout.
- Local application preview now runs on a separate per-preview origin and cannot receive builder
  cookies. Missing-token access returned 403; CSRF/login, CRUD, refresh persistence, delete/404,
  logout/401, expiry, and idempotent stop were exercised against the final checkpoint.
- Live regeneration `01a157df-5504-7377-9469-2147e0b92e94` preserved a manual developer edit,
  produced verified merged artifact `01a157df-5516-7399-8c05-e6c1ce629eaf` (SHA-256
  `d858806a77…`), and passed environment, installs, migrations, backend/frontend checks, build,
  and network isolation. Verified export v3 `01a157e0-3dc6-7013-9bf4-7e48f2cd6d98`
  (`395e13afdb…`) retained the edit. A fresh merged preview passed frontend 200, CSRF 204,
  login/user 200, logout 200, post-logout 401, and was stopped.
- Successful and failed coding attempts persist hash-verified, secret-filtered source checkpoints;
  every retry starts a fresh sandbox from the newest checkpoint; and source review/export select
  that checkpoint instead of the untouched base template. Resume was proven live when failed
  api-client and repair attempts continued from their partial checkpoints.
- A completed run can no longer outrun its artifact verification state. Final verification now
  locks the exact verification task/attempt, requires its matching `stage_complete` checkpoint,
  promotes that checkpoint to `verified` with task evidence, and only then completes the run.
  A one-way migration safely promoted eligible historical completed-run checkpoints; authenticated
  Khmer Chrome now exposes the resulting verified-source download separately from older partial,
  unverified base/export artifacts.
- Signed object-storage URLs are not used yet; downloads are authorized server streams.
  If introduced later, expiry semantics must follow `docs/access-control.md`.
- Public registration remains enabled from the preserved starter. Production policy
  must decide whether registration is open or invitation-only before deployment.

## TOR2Build Standard v1 implementation status

- `tor2build-standard@1.0.0` is `supported`, eligible, and the new-project default.
  All thirteen promotion gates passed for exact artifact `004c3d1d…8b8d2`.
- Generation configuration now freezes all eleven capability decisions, exact
  toolchains, languages, timezone, authorization scope, policies, documentation,
  exports, deviations, and exclusions. Server validation resolves the exact
  standard profile and rejects an enabled capability unless that profile version
  marks it supported.
- Preset manifests and executable renderers are resolved independently by exact
  `id@version`. The supported `0.1.2` template is frozen under a versioned path and
  verified by a raw template-tree digest before rendering, preserving existing
  approved projects.
- `business-web-laravel-vue-pg@1.0.0` enables ordinary generation for its supported
  web capability boundary. Reports/exports remain validating until generated-application
  report behavior has representative evidence. The synthetic fixture path remains default-off and
  allowlisted. Existing approved 0.1.2 snapshots retain their original binding.
- Every source export includes artifact-bound JSON and Markdown conformance reports.
  The representative export passed clean reinstall, isolated runtime, MFA, and EN/KM
  document inspection. Customer application readiness still depends on its own gates.
- Representative blocked fixtures cover POS monetary, LIG savings/lending/ledger,
  mobile/offline, and GIS/search. Those capabilities remain validating or unsupported;
  a required TOR capability cannot be marked not applicable or enabled under this profile.

## Remaining authorized release gates

P10 preset verification and local technical acceptance are complete. Human-only review gates
were owner-waived and are not prerequisites for continued local use. For production, provide a
deployment target, private object store, secret manager, hostname/TLS path, and alert destination.
Then run the object restore drill, staging smoke, and a separate production/DNS authorization. These external
steps are not silently included in the local release-candidate result.
