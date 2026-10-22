# Operations, usage, retention, and recovery

## Usage accounting and limits

`usage_reservations` is the pre-dispatch authority. A workspace row lock serializes
reservation decisions across projects; optional project limits apply in addition to the
workspace defaults. Model input/output tokens, chargeable extraction units, sandbox seconds,
and stored bytes are separate dimensions. Each generation attempt and each extraction queue
attempt gets its own idempotency key, so genuine retries count while duplicate reconciliation
callbacks do not. Provider-reported values are `measured`; locally derived values are
`estimated`; an ambiguous call is `unknown` and consumes its full conservative reservation
until an operator reconciles it. The API deliberately displays no money because no approved,
versioned price source is configured and this ledger is not an invoice.

Owners configure overrides in `usage_limits`; defaults come from `.env.example`. A rejected
reservation occurs before provider or sandbox work and names the exhausted dimension.
`GET /api/projects/{project}/operations/usage` is tenant scoped. Correlation uses the request
ID in the response and logging context, then durable run/task/attempt IDs across workers.

## Operational visibility

`GET /api/projects/{project}/operations/metrics` is owner-only and reports pending queue age,
attempt duration/failures, running attempts, stuck generation runs, and the explicitly
external sandbox-capacity state. Configure an external scraper and alert receiver only after
authorization. Suggested initial alerts: readiness unavailable for 2 minutes, oldest queue
item over 5 minutes, a generation lease over 15 minutes, failure rate over 10% for 15 minutes,
private storage over 80% of its approved limit, or no scheduler heartbeat for 2 minutes.
These thresholds are proposals until staging load evidence exists.

Safe automated recovery is limited to durable idempotent generation dispatches through
`php artisan generation:recover`. It cannot promote stale callbacks or candidate-only output.
Manual recovery: identify request/run/task/attempt IDs; revoke or wait out the lease; retain
redacted logs and immutable artifacts; reconcile unknown usage; confirm current membership;
then redispatch only the pending idempotent task. For irreversible or ambiguous publication,
create a new run instead of editing evidence in place.

## Retention and deletion

The project owner explicitly enables a retention policy through the operations API. Categories
cover original uploads, extracted text, retrieval indexes, provider prompts/responses,
document versions, generated archives, application logs, and sandbox files. Provider payloads
use `store=false`; zero days means TOR2Build does not intentionally retain provider prompts or
responses. The scheduled `retention:enforce --execute` command blocks a project with active
jobs, deletes eligible private bytes, and preserves expired database records as audit-safe
tombstones. Run without `--execute` for a dry run. Expired artifacts are denied at download
time even if bytes remain during a failed deletion retry.

Tenant deletion is an owner-authorized audited request. Active operations or generation runs
produce a visible blocker. A request without blockers is `awaiting_approval`; actual tenant
database destruction is deliberately not automatic because dependent immutable evidence,
legal hold, backup policy, and a second approval must be reviewed for the selected deployment.
This is a remaining human/operator gate, not a claim of immediate erasure. Backups have their
own lifecycle and external OpenAI/E2B/provider retention follows those providers' verified
capabilities and contracts; TOR2Build cannot promise immediate external or backup erasure.

## Log safety

Application logs contain IDs, states, durations, and stable error codes—not raw TOR text,
provider prompts, credentials, leases, or full sandbox output. Worker feedback is bounded and
redacted. Configure production logs to stderr/daily rotation and grant operators read-only
access. Never enable debug in production or send logs to an alert destination before approval.
