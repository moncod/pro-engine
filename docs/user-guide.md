# TOR2Build user guide

1. Sign in, then open **Settings → ChatGPT connection**. Choose **Continue with ChatGPT**,
   authorize ChatGPT plan usage, and leave **Automatic — TOR2Build recommended** selected
   or choose a returned catalog model manually. The catalog is not an entitlement check;
   only a successfully completed inference confirms access for that request. ChatGPT plan
   usage is subject to plan eligibility, limits, credits, and workspace controls. Reconnect
   when the grant expires or is revoked;
   use Disconnect to revoke the renewable session and erase the locally stored credentials.
   Coding generation uses Codex app-server with this OAuth connection by default, so it
   does not need `OPENAI_API_KEY`. The direct OpenAI provider remains an operator-selected
   fallback.
   If a manually selected model disappears from the refreshed account catalog, the setting
   remains visible with a warning while requests temporarily use the automatic recommendation.
2. Select the correct workspace and project. Your role controls upload, edit,
   review, approval, generation, export, and workspace administration independently.
3. Upload a private PDF or DOCX. After document extraction finishes, TOR2Build automatically
   starts AI analysis and prepares an editable project-specification draft. The source review
   screen is populated with a source overview, objectives, suggested actors, entities,
   workflows, API intentions, and the maintained generation stack. Confirm the source
   hash/status and review every extracted segment. Existing ready sources that predate this
   feature can be analyzed with **Start AI analysis**. Scan-only pages require manual
   correction because OCR is not implemented. Treat citations as evidence anchors, not proof
   that the extraction is correct.
4. Review or edit the proposed overview, objectives, actors, entities, workflows, and
   requirements in English or Khmer. Resolve mandatory clarifications and conflicts. AI
   proposals without evidence remain explicitly marked. Automatic suggestions never approve
   or start generation on the user's behalf: a reviewer creates an immutable approved
   specification snapshot only after the evidence and editable draft are acceptable.
5. Use **Project assistant** in the requirements workspace to explain the current
   specification, identify missing information, or prepare clearer wording for one selected
   requirement. Responses are limited to the current project's bounded requirement and source
   context. Check the displayed assumptions and exact evidence references. A wording proposal
   only fills the existing edit form; it is not saved or approved until an editor reviews it
   and explicitly saves a new requirement revision. Each request consumes metered model usage.
6. Generate the seven document groups from a draft or approved snapshot. Review provenance,
   Khmer terminology warnings, and any proposed requirement changes. Download only current
   private PDF/DOCX artifacts; stale or expired artifacts are not authoritative. While generation
   is active, the progress stage and percentage update automatically. If you edit a requirement or
   document section without saving, TOR2Build displays an unsaved-changes notice, keeps polling from
   replacing that draft, and asks before navigation, reload, or close discards it. Interface-language
   changes preserve the current editor state. Classify a saved section edit as document-only or a
   requirement change. Requirement changes appear in the Requirements workspace, where an editor
   must either apply the proposed wording as a traceable requirement revision or reject the proposal.
7. After approving the specification, open the generation section and select **Start
   generation**. The server binds the latest approved immutable snapshot, creates an
   idempotent run, and queues it for Codex/local-Docker processing. Keep the queue worker and
   scheduler running. Refresh the run list to review each task, attempt, and redacted failure.
   A source archive remains incomplete until its own verification task passes.
8. After a generation run completes P10 verification, select **Start preview**. Provisioning
   runs in the background and normally takes several minutes while locked dependencies,
   migrations, seed data, and the production frontend build are prepared. When the state is
   **Active**, use **Open preview** and sign in with the temporary synthetic credentials shown
   beside it. The preview is isolated from builder credentials and general network egress,
   expires after 15 minutes, and can be removed early with **Stop preview**. The local default
   origin is a unique `*.preview.localhost:8201` hostname; keep `build-worker`, the queue worker,
   Docker, and the scheduler running while using it.
9. For developer edits, create and download a verified source export, edit it locally, then use
   the regeneration form to select that exact baseline, upload the edited ZIP, and select the
   newly generated candidate revision. Review BASE/CURRENT/CANDIDATE. Resolve every add/add,
   overlapping, binary, or modify/delete conflict, then select **Verify merged application**.
   The merged tree becomes the source used by preview and subsequent exports only after its own
   locked installs, migrations, tests, build, and isolation checks all pass.
10. A project owner can view usage and pending reservations, set retention, and request tenant
    deletion. Unknown provider usage is intentionally conservative. Active jobs block deletion.
11. The notification bell keeps durable alerts for AI analysis that is ready for review,
    completed or failed document generation, and completed or failed application generation.
    The unread badge updates periodically and when the browser regains focus. Select an alert
    to mark it read and open the relevant project section, or use **Mark all read**. Duplicate
    worker callbacks do not create duplicate alerts, and users can only read their own alerts.

If a job is stuck, record the request ID and run/task/attempt ID, avoid repeated clicks, and
give them to an operator. Do not paste secrets or raw confidential TOR contents into defect
reports. Human UAT acceptance remains unsigned in `docs/uat-checklist.md`.
