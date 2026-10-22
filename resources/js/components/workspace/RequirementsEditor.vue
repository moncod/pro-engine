<script setup lang="ts">
import {
    Check,
    FileCheck2,
    LoaderCircle,
    Pencil,
    Plus,
    RefreshCw,
    Sparkles,
    X,
} from '@lucide/vue';
import { computed, inject, ref } from 'vue';
import { toast } from 'vue-sonner';
import LiveProcessStatus from '@/components/workspace/LiveProcessStatus.vue';
import { useLocale } from '@/composables/useLocale';
import { useLivePolling } from '@/composables/useLivePolling';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';

interface Project {
    id: string;
    name: string;
    draft_version: number;
    status: string;
}
interface Revision {
    id: string;
    revision: number;
    origin: string;
    title: string;
    statement: string;
    acceptance_criteria: string[];
}
interface Requirement {
    id: string;
    code: string;
    type: string;
    lock_version: number;
    revisions: Revision[];
}
interface DocumentChangeProposal {
    id: string;
    section_key: string;
    requirement_ids: string[];
    proposed_text: string;
    status: 'needs_review';
    created_at: string;
}
interface Question {
    id: string;
    question: string;
    answer: string | null;
    required_for_approval: boolean;
    impacted_items: Record<string, string[]> | null;
}
interface Conflict {
    id: string;
    description: string;
    mandatory: boolean;
    resolved_at: string | null;
}
interface Review {
    questions: Question[];
    conflicts: Conflict[];
    runs: Array<{
        id: string;
        provider: string;
        model: string;
        status: string;
        cost_status: string;
    }>;
    readiness: {
        documents: boolean;
        code_generation: boolean;
        required_questions: number;
        mandatory_conflicts: number;
        needs_review_segments: number;
    };
}
interface AssistantResult {
    answer: string;
    assumptions: string[];
    references: Array<{
        requirement_code: string | null;
        source_segment_id: string | null;
        quote: string | null;
    }>;
    proposed_change: {
        requirement_id: string | null;
        title: string | null;
        statement: string | null;
        acceptance_criteria: string[];
        rationale: string | null;
    } | null;
}

const projectContext = inject<Project>('project');
if (!projectContext) throw new Error('Project workspace context is required.');
const project = projectContext;
const { locale, t } = useLocale();

const requirements = ref<Requirement[]>([]);
const documentProposals = ref<DocumentChangeProposal[]>([]);
const proposalNotes = ref<Record<string, string>>({});
const title = ref('');
const statement = ref('');
const criterion = ref('');
const type = ref('functional');
const origin = ref('user_decision');
const loading = ref(true);
const saving = ref(false);
const approving = ref(false);
const error = ref('');
const approval = ref<{ version: number; content_hash: string } | null>(null);
const review = ref<Review | null>(null);
const answers = ref<Record<string, string>>({});
const conflictDecisions = ref<Record<string, string>>({});
const editing = ref<string | null>(null);
const editTitle = ref('');
const editStatement = ref('');
const editCriteria = ref('');
const editOrigin = ref('user_decision');
const editBaseline = ref('');
const activeProposalId = ref<string | null>(null);
const activeAction = ref('');
const assistantAction = ref<'explain' | 'find_missing' | 'improve_wording'>(
    'explain',
);
const assistantQuestion = ref('');
const assistantRequirementId = ref('');
const assistantLoading = ref(false);
const assistantResult = ref<AssistantResult | null>(null);
const editSnapshot = (): string =>
    JSON.stringify({
        title: editTitle.value,
        statement: editStatement.value,
        criteria: editCriteria.value,
        origin: editOrigin.value,
    });
const editDirty = computed(
    () => editing.value !== null && editSnapshot() !== editBaseline.value,
);
const unsavedChanges = computed(
    () =>
        title.value.trim() !== '' ||
        statement.value.trim() !== '' ||
        criterion.value.trim() !== '' ||
        editDirty.value ||
        Object.values(answers.value).some((value) => value.trim() !== '') ||
        Object.values(conflictDecisions.value).some(
            (value) => value.trim() !== '',
        ) ||
        Object.values(proposalNotes.value).some((value) => value.trim() !== ''),
);
const { confirmDiscard } = useUnsavedChanges(unsavedChanges, () =>
    t('common.unsavedChangesWarning'),
);
const processActive = computed(() =>
    Boolean(
        review.value?.runs.some((run) =>
            ['queued', 'processing'].includes(run.status),
        ),
    ),
);
const interactionLocked = computed(
    () =>
        project.status === 'archived' ||
        processActive.value ||
        saving.value ||
        approving.value ||
        activeAction.value !== '',
);

function requirementTypeLabel(value: string): string {
    return (
        {
            functional: t('requirements.functional'),
            nonfunctional: t('requirements.nonfunctional'),
            business_rule: t('requirements.businessRule'),
            constraint: t('requirements.constraint'),
            deliverable: t('requirements.deliverable'),
            exclusion: t('requirements.exclusion'),
        }[value] ?? value.replaceAll('_', ' ')
    );
}

function originLabel(value?: string): string {
    return (
        {
            user_decision: t('requirements.userDecision'),
            tor_evidence: t('requirements.torEvidence'),
            ai_proposal: t('requirements.aiProposal'),
        }[value ?? ''] ?? (value ?? '').replaceAll('_', ' ')
    );
}

function runStatusLabel(value: string): string {
    return (
        {
            queued: t('requirements.statusQueued'),
            processing: t('requirements.statusProcessing'),
            ready: t('requirements.statusReady'),
            failed: t('requirements.statusFailed'),
            cancelled: t('requirements.statusCancelled'),
        }[value] ?? value.replaceAll('_', ' ')
    );
}

function costStatusLabel(value: string): string {
    return value === 'measured'
        ? t('requirements.costMeasured')
        : t('requirements.costUnknown');
}

async function askAssistant(): Promise<void> {
    assistantLoading.value = true;
    assistantResult.value = null;
    error.value = '';
    try {
        const response = await fetch(`/api/projects/${project.id}/assistant`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({
                action: assistantAction.value,
                language: locale.value,
                question: assistantQuestion.value || null,
                requirement_id:
                    assistantAction.value === 'improve_wording'
                        ? assistantRequirementId.value
                        : null,
            }),
        });
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ?? t('requirements.assistantFailed'),
            );
        assistantResult.value = body.data;
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : t('requirements.assistantFailed');
    } finally {
        assistantLoading.value = false;
    }
}

function reviewAssistantProposal(): void {
    const proposal = assistantResult.value?.proposed_change;
    if (!proposal?.requirement_id) return;
    const requirement = requirements.value.find(
        (item) => item.id === proposal.requirement_id,
    );
    if (!requirement) return;
    if (!startEdit(requirement)) return;
    editTitle.value = proposal.title ?? editTitle.value;
    editStatement.value = proposal.statement ?? editStatement.value;
    if (proposal.acceptance_criteria.length)
        editCriteria.value = proposal.acceptance_criteria.join('\n');
}

function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

async function loadRequirements() {
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/requirements`,
            {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ?? 'Unable to load requirements.',
            );
        requirements.value = body.data;
        documentProposals.value = body.meta.document_change_proposals ?? [];
        project.draft_version = body.meta.draft_version;
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to load requirements.';
    } finally {
        loading.value = false;
    }
}

async function loadReview() {
    try {
        const response = await fetch(
            `/api/projects/${project.id}/specification-review`,
            {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ?? 'Unable to load review state.',
            );
        review.value = body.data;
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to load review state.';
    }
}

async function answerQuestion(question: Question) {
    const answer = answers.value[question.id];
    if (!answer) return;
    activeAction.value = `answer:${question.id}`;
    const response = await fetch(
        `/api/projects/${project.id}/clarifications/${question.id}/answer`,
        {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({ answer }),
        },
    );
    const body = await response.json();
    if (!response.ok) {
        error.value = body.error?.message ?? 'Unable to record the answer.';
        activeAction.value = '';
        return;
    }
    await loadReview();
    delete answers.value[question.id];
    activeAction.value = '';
}

async function resolveConflict(conflict: Conflict) {
    const decision = conflictDecisions.value[conflict.id];
    if (!decision) return;
    activeAction.value = `conflict:${conflict.id}`;
    const response = await fetch(
        `/api/projects/${project.id}/conflicts/${conflict.id}/resolve`,
        {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({ decision, rationale: decision }),
        },
    );
    const body = await response.json();
    if (!response.ok) {
        error.value = body.error?.message ?? 'Unable to resolve the conflict.';
        activeAction.value = '';
        return;
    }
    await loadReview();
    delete conflictDecisions.value[conflict.id];
    activeAction.value = '';
}

async function cancelRun(runId: string) {
    activeAction.value = `cancel:${runId}`;
    const response = await fetch(
        `/api/projects/${project.id}/ai-extractions/${runId}/cancel`,
        {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        },
    );
    const body = await response.json();
    if (!response.ok) {
        error.value = body.error?.message ?? 'Unable to cancel extraction.';
        activeAction.value = '';
        return;
    }
    await loadReview();
    activeAction.value = '';
}

async function createRequirement() {
    saving.value = true;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/requirements`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    type: type.value,
                    origin: origin.value,
                    title: title.value,
                    statement: statement.value,
                    acceptance_criteria: [criterion.value],
                }),
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ?? 'Unable to save requirement.',
            );
        requirements.value.push(body.data);
        await loadRequirements();
        title.value = '';
        statement.value = '';
        criterion.value = '';
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to save requirement.';
    } finally {
        saving.value = false;
    }
}
function startEdit(requirement: Requirement): boolean {
    if (editDirty.value && !window.confirm(t('common.unsavedChangesWarning')))
        return false;
    const revision = requirement.revisions[0];
    editing.value = requirement.id;
    editTitle.value = revision?.title ?? '';
    editStatement.value = revision?.statement ?? '';
    editCriteria.value = revision?.acceptance_criteria.join('\n') ?? '';
    editOrigin.value = revision?.origin ?? 'ai_proposal';
    editBaseline.value = editSnapshot();
    activeProposalId.value = null;

    return true;
}
function reviewDocumentProposal(
    proposal: DocumentChangeProposal,
    requirementCode: string,
): void {
    const requirement = requirements.value.find(
        (item) => item.code === requirementCode,
    );
    if (!requirement || !startEdit(requirement)) return;
    activeProposalId.value = proposal.id;
    editStatement.value = proposal.proposed_text;
}
function cancelEdit(): void {
    if (editDirty.value && !window.confirm(t('common.unsavedChangesWarning')))
        return;
    editing.value = null;
    editBaseline.value = '';
    activeProposalId.value = null;
}
async function saveEdit(requirement: Requirement) {
    saving.value = true;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/requirements/${requirement.id}`,
            {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    origin: editOrigin.value,
                    title: editTitle.value,
                    statement: editStatement.value,
                    acceptance_criteria: editCriteria.value
                        .split('\n')
                        .map((item) => item.trim())
                        .filter(Boolean),
                    lock_version: requirement.lock_version,
                    document_change_proposal_id: activeProposalId.value,
                }),
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ?? 'Unable to update requirement.',
            );
        if (activeProposalId.value)
            delete proposalNotes.value[activeProposalId.value];
        editing.value = null;
        editBaseline.value = '';
        activeProposalId.value = null;
        await loadRequirements();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to update requirement.';
    } finally {
        saving.value = false;
    }
}

async function rejectDocumentProposal(proposal: DocumentChangeProposal) {
    const note = proposalNotes.value[proposal.id]?.trim();
    if (!note) {
        error.value = t('requirements.documentProposalNoteRequired');
        return;
    }
    if (!window.confirm(t('requirements.documentProposalRejectConfirm')))
        return;
    activeAction.value = `proposal:${proposal.id}`;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/document-change-proposals/${proposal.id}`,
            {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ decision: 'rejected', note }),
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ??
                    t('requirements.documentProposalResolveFailed'),
            );
        await loadRequirements();
        delete proposalNotes.value[proposal.id];
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : t('requirements.documentProposalResolveFailed');
    } finally {
        activeAction.value = '';
    }
}

async function approve() {
    approving.value = true;
    error.value = '';
    approval.value = null;
    try {
        const response = await fetch(
            `/api/projects/${project.id}/specifications/approve`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ draft_version: project.draft_version }),
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(
                body.error?.message ?? 'Approval is not available.',
            );
        approval.value = body.data;
        toast.success(
            `${t('requirements.approvalSuccess')} v${body.data.version}`,
        );
    } catch (cause) {
        const message =
            cause instanceof Error
                ? cause.message
                : 'Approval is not available.';
        error.value = message;
        toast.error(`${t('requirements.approvalFailed')}: ${message}`);
    } finally {
        approving.value = false;
    }
}

const { refreshing, lastUpdatedAt, refreshNow } = useLivePolling(
    async () => {
        await Promise.all([loadRequirements(), loadReview()]);
    },
    { active: () => processActive.value },
);
</script>

<template>
    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <section class="rounded-xl border bg-card p-5 shadow-sm">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold">
                        {{ t('requirements.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ t('requirements.help') }}
                    </p>
                </div>
                <button
                    class="rounded-md border p-2"
                    :aria-label="t('common.refresh')"
                    :disabled="loading || refreshing"
                    @click="refreshNow"
                >
                    <LoaderCircle v-if="loading" class="size-4 animate-spin" />
                    <RefreshCw v-else class="size-4" />
                </button>
            </div>
            <LiveProcessStatus
                class="mt-4"
                :active="processActive"
                :label="t('process.inProgress')"
                :last-updated-at="lastUpdatedAt"
            />
            <p
                v-if="unsavedChanges"
                role="status"
                class="mt-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
            >
                {{ t('common.unsavedChanges') }}
            </p>
            <p v-if="loading" class="mt-8 text-sm text-muted-foreground">
                {{ t('requirements.loading') }}
            </p>
            <section
                v-if="!loading && documentProposals.length"
                class="mt-5 rounded-lg border border-amber-300 bg-amber-50/70 p-4 dark:border-amber-800 dark:bg-amber-950/20"
            >
                <h3 class="font-semibold text-amber-950 dark:text-amber-100">
                    {{ t('requirements.documentProposalsTitle') }}
                </h3>
                <p
                    class="mt-1 text-sm text-amber-900/80 dark:text-amber-200/80"
                >
                    {{ t('requirements.documentProposalsHelp') }}
                </p>
                <article
                    v-for="proposal in documentProposals"
                    :key="proposal.id"
                    class="mt-3 rounded-md border border-amber-300 bg-background p-3 dark:border-amber-800"
                >
                    <p
                        class="text-xs font-semibold text-amber-800 dark:text-amber-300"
                    >
                        {{ proposal.section_key }} ·
                        {{ proposal.requirement_ids.join(', ') }}
                    </p>
                    <p class="mt-2 line-clamp-4 text-sm whitespace-pre-wrap">
                        {{ proposal.proposed_text }}
                    </p>
                    <textarea
                        v-model="proposalNotes[proposal.id]"
                        rows="2"
                        maxlength="3000"
                        class="mt-3 w-full rounded-md border bg-background p-2 text-sm"
                        :placeholder="t('requirements.documentProposalNote')"
                    />
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            v-for="code in proposal.requirement_ids"
                            :key="code"
                            class="cursor-pointer rounded-md bg-amber-700 px-3 py-1.5 text-sm text-white disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="interactionLocked"
                            @click="reviewDocumentProposal(proposal, code)"
                        >
                            {{ t('requirements.documentProposalReview') }}
                            {{ code }}
                        </button>
                        <button
                            class="cursor-pointer rounded-md border px-3 py-1.5 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="interactionLocked"
                            @click="rejectDocumentProposal(proposal)"
                        >
                            <LoaderCircle
                                v-if="
                                    activeAction === `proposal:${proposal.id}`
                                "
                                class="mr-1 inline size-4 animate-spin"
                            />
                            {{ t('requirements.documentProposalReject') }}
                        </button>
                    </div>
                </article>
            </section>
            <div v-if="!loading && requirements.length" class="mt-5 space-y-3">
                <article
                    v-for="requirement in requirements"
                    :key="requirement.id"
                    class="rounded-lg border p-4"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <strong class="font-mono text-sm text-emerald-700">{{
                            requirement.code
                        }}</strong
                        ><span
                            class="rounded-full bg-muted px-2 py-0.5 text-xs"
                            >{{ requirementTypeLabel(requirement.type) }}</span
                        ><span class="text-xs text-muted-foreground"
                            >{{ t('requirements.revision') }}
                            {{ requirement.revisions[0]?.revision }}</span
                        >
                    </div>
                    <div
                        v-if="editing === requirement.id"
                        class="mt-4 space-y-3 rounded-md bg-muted/40 p-3"
                    >
                        <p
                            v-if="activeProposalId"
                            class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
                        >
                            {{ t('requirements.documentProposalSaveHelp') }}
                        </p>
                        <input
                            v-model="editTitle"
                            class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                            maxlength="255"
                        />
                        <textarea
                            v-model="editStatement"
                            class="w-full rounded-md border bg-background p-3 text-sm"
                            rows="4"
                            maxlength="10000"
                        />
                        <textarea
                            v-model="editCriteria"
                            class="w-full rounded-md border bg-background p-3 text-sm"
                            rows="3"
                            :placeholder="t('requirements.criteriaOnePerLine')"
                        />
                        <div class="flex gap-2">
                            <button
                                :disabled="interactionLocked"
                                class="rounded-md bg-emerald-700 px-3 py-2 text-sm text-white disabled:opacity-50"
                                @click="saveEdit(requirement)"
                            >
                                <LoaderCircle
                                    v-if="saving"
                                    class="mr-1 inline size-4 animate-spin"
                                />
                                {{
                                    saving
                                        ? t('common.saving')
                                        : t('common.save')
                                }}
                            </button>
                            <button
                                class="flex items-center gap-1 rounded-md border px-3 py-2 text-sm"
                                @click="cancelEdit"
                            >
                                <X class="size-4" />{{ t('common.cancel') }}
                            </button>
                        </div>
                    </div>
                    <template v-else>
                        <h3 class="mt-3 font-medium">
                            {{ requirement.revisions[0]?.title }}
                        </h3>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ requirement.revisions[0]?.statement }}
                        </p>
                        <ul class="mt-3 space-y-1 text-sm">
                            <li
                                v-for="item in requirement.revisions[0]
                                    ?.acceptance_criteria"
                                :key="item"
                                class="flex gap-2"
                            >
                                <Check
                                    class="mt-0.5 size-4 text-emerald-600"
                                />{{ item }}
                            </li>
                        </ul>
                        <p class="mt-3 text-xs text-muted-foreground">
                            {{ t('requirements.origin') }}:
                            {{ originLabel(requirement.revisions[0]?.origin) }}
                        </p>
                        <details
                            v-if="requirement.revisions.length > 1"
                            class="mt-3 rounded-md bg-muted p-2 text-xs"
                        >
                            <summary>{{ t('requirements.diff') }}</summary>
                            <p class="mt-2 text-red-700 line-through">
                                {{ requirement.revisions[1]?.statement }}
                            </p>
                            <p class="mt-1 text-emerald-700">
                                {{ requirement.revisions[0]?.statement }}
                            </p>
                        </details>
                        <button
                            class="mt-3 flex items-center gap-1 rounded-md border px-3 py-1.5 text-xs"
                            :disabled="interactionLocked"
                            @click="startEdit(requirement)"
                        >
                            <Pencil class="size-3.5" />{{ t('common.edit') }}
                        </button>
                    </template>
                </article>
            </div>
            <div
                v-else
                class="mt-6 rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                {{ t('requirements.empty') }}
            </div>
            <div class="mt-5 border-t pt-5">
                <button
                    :disabled="interactionLocked || !requirements.length"
                    class="flex items-center gap-2 rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-40"
                    @click="approve"
                >
                    <LoaderCircle
                        v-if="approving"
                        class="size-4 animate-spin"
                    />
                    <FileCheck2 v-else class="size-4" />{{
                        approving
                            ? t('requirements.approving')
                            : `${t('requirements.approveDraft')} v${project.draft_version}`
                    }}
                </button>
                <p
                    v-if="approval"
                    role="status"
                    aria-live="polite"
                    class="mt-3 rounded-md border border-emerald-300 bg-emerald-50 p-3 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200"
                >
                    <Check class="mr-1 inline size-4" />
                    {{ t('requirements.approvalSuccess') }} —
                    {{ t('requirements.approvedSnapshot') }} v{{
                        approval.version
                    }}
                </p>
            </div>
        </section>

        <aside class="h-fit space-y-5">
            <section class="rounded-xl border bg-card p-5 shadow-sm">
                <div class="flex items-center gap-2">
                    <Sparkles class="size-5 text-violet-600" />
                    <h2 class="font-semibold">
                        {{ t('requirements.assistantTitle') }}
                    </h2>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('requirements.assistantHelp') }}
                </p>
                <label class="mt-4 block text-sm font-medium">
                    {{ t('requirements.assistantAction') }}
                    <select
                        v-model="assistantAction"
                        class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="explain">
                            {{ t('requirements.assistantExplain') }}
                        </option>
                        <option value="find_missing">
                            {{ t('requirements.assistantMissing') }}
                        </option>
                        <option value="improve_wording">
                            {{ t('requirements.assistantImprove') }}
                        </option>
                    </select>
                </label>
                <label
                    v-if="assistantAction === 'improve_wording'"
                    class="mt-3 block text-sm font-medium"
                >
                    {{ t('requirements.assistantRequirement') }}
                    <select
                        v-model="assistantRequirementId"
                        required
                        class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="" disabled>
                            {{ t('requirements.assistantChooseRequirement') }}
                        </option>
                        <option
                            v-for="item in requirements"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.code }} · {{ item.revisions[0]?.title }}
                        </option>
                    </select>
                </label>
                <label class="mt-3 block text-sm font-medium">
                    {{ t('requirements.assistantQuestion') }}
                    <textarea
                        v-model="assistantQuestion"
                        rows="2"
                        maxlength="1000"
                        class="mt-1.5 w-full rounded-md border bg-background p-2 text-sm"
                        :placeholder="t('requirements.assistantPlaceholder')"
                    />
                </label>
                <button
                    class="mt-3 flex w-full cursor-pointer items-center justify-center gap-2 rounded-md bg-violet-700 px-4 py-2 text-sm text-white disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="
                        assistantLoading ||
                        project.status === 'archived' ||
                        (assistantAction === 'improve_wording' &&
                            !assistantRequirementId)
                    "
                    @click="askAssistant"
                >
                    <LoaderCircle
                        v-if="assistantLoading"
                        class="size-4 animate-spin"
                    />
                    <Sparkles v-else class="size-4" />
                    {{
                        assistantLoading
                            ? t('requirements.assistantWorking')
                            : t('requirements.assistantAsk')
                    }}
                </button>
                <div
                    v-if="assistantResult"
                    class="mt-4 rounded-lg border border-violet-200 bg-violet-50/60 p-3 text-sm dark:border-violet-900 dark:bg-violet-950/20"
                >
                    <p class="whitespace-pre-wrap">
                        {{ assistantResult.answer }}
                    </p>
                    <div v-if="assistantResult.references.length" class="mt-3">
                        <p class="text-xs font-semibold">
                            {{ t('requirements.assistantEvidence') }}
                        </p>
                        <ul
                            class="mt-1 space-y-1 text-xs text-muted-foreground"
                        >
                            <li
                                v-for="reference in assistantResult.references"
                                :key="`${reference.requirement_code}-${reference.source_segment_id}-${reference.quote}`"
                            >
                                {{ reference.requirement_code ?? '—'
                                }}<span v-if="reference.quote">
                                    — “{{ reference.quote }}”</span
                                >
                            </li>
                        </ul>
                    </div>
                    <div v-if="assistantResult.assumptions.length" class="mt-3">
                        <p class="text-xs font-semibold">
                            {{ t('requirements.assistantAssumptions') }}
                        </p>
                        <ul
                            class="mt-1 list-disc space-y-1 pl-4 text-xs text-amber-800 dark:text-amber-300"
                        >
                            <li
                                v-for="assumption in assistantResult.assumptions"
                                :key="assumption"
                            >
                                {{ assumption }}
                            </li>
                        </ul>
                    </div>
                    <button
                        v-if="assistantResult.proposed_change"
                        class="mt-3 w-full cursor-pointer rounded-md border border-violet-300 bg-background px-3 py-2 text-xs font-medium"
                        @click="reviewAssistantProposal"
                    >
                        {{ t('requirements.assistantReviewProposal') }}
                    </button>
                    <p class="mt-2 text-[11px] text-muted-foreground">
                        {{ t('requirements.assistantDisclaimer') }}
                    </p>
                </div>
            </section>
            <section class="rounded-xl border bg-card p-5 shadow-sm">
                <h2 class="font-semibold">{{ t('requirements.add') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('requirements.addHelp') }}
                </p>
                <form
                    class="mt-5 space-y-4"
                    @submit.prevent="createRequirement"
                >
                    <label class="block text-sm font-medium"
                        >{{ t('requirements.type')
                        }}<select
                            v-model="type"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="functional">
                                {{ t('requirements.functional') }}
                            </option>
                            <option value="nonfunctional">
                                {{ t('requirements.nonfunctional') }}
                            </option>
                            <option value="business_rule">
                                {{ t('requirements.businessRule') }}
                            </option>
                            <option value="constraint">
                                {{ t('requirements.constraint') }}
                            </option>
                            <option value="deliverable">
                                {{ t('requirements.deliverable') }}
                            </option>
                            <option value="exclusion">
                                {{ t('requirements.exclusion') }}
                            </option>
                        </select></label
                    ><label class="block text-sm font-medium"
                        >{{ t('requirements.origin')
                        }}<select
                            v-model="origin"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="user_decision">
                                {{ t('requirements.userDecision') }}
                            </option>
                            <option value="tor_evidence">
                                {{ t('requirements.torEvidence') }}
                            </option>
                            <option value="ai_proposal">
                                {{ t('requirements.aiProposal') }}
                            </option>
                        </select></label
                    ><label class="block text-sm font-medium"
                        >{{ t('requirements.formTitle')
                        }}<input
                            v-model="title"
                            required
                            maxlength="255"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="block text-sm font-medium"
                        >{{ t('requirements.statement')
                        }}<textarea
                            v-model="statement"
                            required
                            rows="4"
                            maxlength="10000"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                        /></label
                    ><label class="block text-sm font-medium"
                        >{{ t('requirements.criterion')
                        }}<textarea
                            v-model="criterion"
                            required
                            rows="3"
                            maxlength="2000"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                        />
                    </label>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                    <button
                        :disabled="interactionLocked"
                        class="flex w-full items-center justify-center gap-2 rounded-md bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white disabled:opacity-50"
                    >
                        <LoaderCircle
                            v-if="saving"
                            class="size-4 animate-spin"
                        />
                        <Plus v-else class="size-4" />{{
                            saving
                                ? t('requirements.saving')
                                : t('requirements.add')
                        }}
                    </button>
                </form>
                <div v-if="review" class="mt-6 border-t pt-5">
                    <h2 class="font-semibold">
                        {{ t('requirements.review') }}
                    </h2>
                    <p
                        class="mt-2 text-sm"
                        :class="
                            review.readiness.documents
                                ? 'text-emerald-700'
                                : 'text-amber-700'
                        "
                    >
                        {{ t('requirements.documents') }}:
                        {{
                            review.readiness.documents
                                ? t('requirements.ready')
                                : t('requirements.draftOnly')
                        }}
                        · {{ t('requirements.code') }}:
                        {{
                            review.readiness.code_generation
                                ? t('requirements.ready')
                                : t('requirements.blocked')
                        }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ review.readiness.required_questions }}
                        {{ t('requirements.requiredQuestions') }} ·
                        {{ review.readiness.mandatory_conflicts }}
                        {{ t('requirements.mandatoryConflicts') }} ·
                        {{ review.readiness.needs_review_segments }}
                        {{ t('requirements.clausesNeedReview') }}
                    </p>
                    <div
                        v-for="question in review.questions.filter(
                            (item) => !item.answer,
                        )"
                        :key="question.id"
                        class="mt-4 rounded-lg border p-3"
                    >
                        <p class="text-sm font-medium">
                            {{ question.question }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ t('requirements.impacts') }}
                            {{ JSON.stringify(question.impacted_items) }}
                        </p>
                        <textarea
                            v-model="answers[question.id]"
                            class="mt-2 w-full rounded-md border bg-background p-2 text-sm"
                            rows="2"
                        />
                        <button
                            :disabled="interactionLocked"
                            class="mt-2 rounded-md border px-3 py-1.5 text-sm"
                            @click="answerQuestion(question)"
                        >
                            <LoaderCircle
                                v-if="activeAction === `answer:${question.id}`"
                                class="mr-1 inline size-4 animate-spin"
                            />
                            {{ t('requirements.recordAnswer') }}
                        </button>
                    </div>
                    <div
                        v-for="conflict in review.conflicts.filter(
                            (item) => !item.resolved_at,
                        )"
                        :key="conflict.id"
                        class="mt-4 rounded-lg border border-amber-500/40 p-3"
                    >
                        <p class="text-sm font-medium">
                            {{ conflict.description }}
                        </p>
                        <textarea
                            v-model="conflictDecisions[conflict.id]"
                            class="mt-2 w-full rounded-md border bg-background p-2 text-sm"
                            rows="2"
                            :placeholder="t('requirements.decisionPlaceholder')"
                        />
                        <button
                            :disabled="interactionLocked"
                            class="mt-2 rounded-md border px-3 py-1.5 text-sm"
                            @click="resolveConflict(conflict)"
                        >
                            <LoaderCircle
                                v-if="
                                    activeAction === `conflict:${conflict.id}`
                                "
                                class="mr-1 inline size-4 animate-spin"
                            />
                            {{ t('requirements.approveDeviation') }}
                        </button>
                    </div>
                    <div
                        v-for="run in review.runs"
                        :key="run.id"
                        class="mt-3 text-xs text-muted-foreground"
                    >
                        {{ run.provider }} / {{ run.model }} ·
                        {{ runStatusLabel(run.status) }} ·
                        {{ costStatusLabel(run.cost_status) }}
                        <button
                            v-if="
                                run.status === 'queued' ||
                                run.status === 'processing'
                            "
                            class="ml-2 underline"
                            :disabled="activeAction !== ''"
                            @click="cancelRun(run.id)"
                        >
                            <LoaderCircle
                                v-if="activeAction === `cancel:${run.id}`"
                                class="mr-1 inline size-3 animate-spin"
                            />
                            {{ t('common.cancel') }}
                        </button>
                    </div>
                </div>
            </section>
        </aside>
    </div>
</template>
