<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { computed, inject, ref } from 'vue';
import LiveProcessStatus from '@/components/workspace/LiveProcessStatus.vue';
import { useLocale } from '@/composables/useLocale';
import { useLivePolling } from '@/composables/useLivePolling';
import type { MessageKey } from '@/i18n/messages';

interface Project {
    id: string;
    status: string;
}
interface Preset {
    id: string;
    display_name: string;
    version: string;
    lifecycle: string;
    application_family: string;
    platforms: string[];
    languages: string[];
    stack: Record<string, string>;
    capabilities: Record<string, string>;
    ordinary_generation_enabled: boolean;
    verification_status: string;
}
interface Attempt {
    id: string;
    attempt: number;
    status: string;
    cost_status: string;
    redacted_log?: unknown[] | null;
    failure?: unknown;
    log_loaded?: boolean;
    log_loading?: boolean;
    log_error?: string;
}
interface Task {
    id: string;
    key: string;
    status: string;
    depends_on: string[];
    requirement_ids: string[];
    attempts: Attempt[];
}
interface Run {
    id: string;
    status: string;
    preset_id: string;
    preset_version: string;
    manifest_hash: string;
    specification_snapshot_id: string;
    snapshot_hash: string;
    budgets: Record<'steps' | 'seconds' | 'tokens', [number, number]>;
    tasks: Task[];
    artifacts: Array<{
        id: string;
        kind: string;
        status: string;
        bytes: number;
    }>;
    preview: {
        id?: string;
        status: string;
        reason_code?: string;
        reason?: string;
        url?: string | null;
        expires_at?: string;
        failure?: {
            message?: string;
            diagnostic?: string;
            attempts?: number;
        } | null;
        credentials?: { email: string; password: string } | null;
    };
}
interface Conflict {
    id: string;
    path: string;
    kind: string;
    status: string;
    resolution: string | null;
}
interface Regeneration {
    id: string;
    status: string;
    comparison_hash: string;
    source_snapshot_id: string;
    target_snapshot_id: string;
    merged_hash: string | null;
    conflicts: Conflict[];
}
interface Impact {
    id: string;
    analysis: {
        requirements: Record<'added' | 'changed' | 'removed', string[]>;
        unknown_impact_requirement_ids: string[];
        conservative_review_scope: string[];
    };
}
const project = inject<Project>('project')!;
const { t } = useLocale();
const comparisonSides = ['base', 'current', 'candidate'] as const;
const preset = ref<Preset | null>(null),
    runs = ref<Run[]>([]),
    loading = ref(true),
    cancelling = ref<string | null>(null),
    sourceRun = ref<string | null>(null),
    sourceFiles = ref<Array<{ path: string; bytes: number; sha256: string }>>(
        [],
    ),
    sourcePath = ref(''),
    sourceContent = ref(''),
    regenerations = ref<Regeneration[]>([]),
    impacts = ref<Impact[]>([]),
    diff = ref<Record<'base' | 'current' | 'candidate', string | null> | null>(
        null,
    ),
    diffPath = ref(''),
    exporting = ref<string | null>(null),
    generating = ref(false),
    activeAction = ref(''),
    baselineArtifactId = ref(''),
    candidateArtifactId = ref(''),
    editedArchive = ref<File | null>(null),
    error = ref('');
const processActive = computed(
    () =>
        runs.value.some(
            (run) =>
                !['completed', 'failed', 'cancelled', 'canceled'].includes(
                    run.status,
                ) || run.preview.status === 'provisioning',
        ) ||
        regenerations.value.some((run) =>
            [
                'queued',
                'processing',
                'verification_queued',
                'verifying',
            ].includes(run.status),
        ),
);
const interactionLocked = computed(
    () =>
        project.status === 'archived' ||
        processActive.value ||
        generating.value ||
        cancelling.value !== null ||
        activeAction.value !== '',
);
const statusKeys: Record<string, MessageKey> = {
    planned: 'generation.status.planned',
    queued: 'generation.status.queued',
    waiting: 'generation.status.waiting',
    running: 'generation.status.running',
    processing: 'generation.status.processing',
    completed: 'generation.status.completed',
    succeeded: 'generation.status.succeeded',
    skipped: 'generation.status.skipped',
    failed: 'generation.status.failed',
    cancelled: 'generation.status.cancelled',
    canceled: 'generation.status.canceled',
    awaiting_verification: 'generation.status.awaitingVerification',
    verification_queued: 'generation.status.verificationQueued',
    verifying: 'generation.status.verifying',
    verification_failed: 'generation.status.verificationFailed',
    verified: 'generation.status.verified',
    partial_incomplete: 'generation.status.partialIncomplete',
    available: 'generation.status.available',
    active: 'generation.status.active',
    expired: 'generation.status.expired',
    stopped: 'generation.status.stopped',
    unresolved: 'generation.status.unresolved',
    resolved: 'generation.status.resolved',
};
const capabilityKeys: Record<string, MessageKey> = {
    session_authentication: 'generation.capability.sessionAuthentication',
    role_permissions: 'generation.capability.rolePermissions',
    province_scoping: 'generation.capability.provinceScoping',
    asset_crud: 'generation.capability.assetCrud',
    filtering_pagination: 'generation.capability.filteringPagination',
    khmer_ui: 'generation.capability.khmerUi',
    gis: 'generation.capability.gis',
    flutter: 'generation.capability.flutter',
    offline_sync: 'generation.capability.offlineSync',
    accounting_rules: 'generation.capability.accountingRules',
    legacy_migration: 'generation.capability.legacyMigration',
};
const capabilityStateKeys: Record<string, MessageKey> = {
    template_verified: 'generation.capabilityState.templateVerified',
    ai_task_required: 'generation.capabilityState.aiTaskRequired',
    unsupported: 'generation.capabilityState.unsupported',
};
const costKeys: Record<string, MessageKey> = {
    measured: 'generation.cost.measured',
    estimated: 'generation.cost.estimated',
    unknown: 'generation.cost.unknown',
};
const artifactKeys: Record<string, MessageKey> = {
    'base-source': 'generation.artifact.baseSource',
    'source-export': 'generation.artifact.sourceExport',
    'merged-source': 'generation.artifact.mergedSource',
    'source-checkpoint': 'generation.artifact.verifiedSource',
};
function translatedValue(value: string, keys: Record<string, MessageKey>) {
    return keys[value] ? t(keys[value]) : value.replaceAll('_', ' ');
}
function statusLabel(value: string) {
    return translatedValue(value, statusKeys);
}
function taskLabel(value: string) {
    const exact: Record<string, MessageKey> = {
        'render-base': 'generation.task.renderBase',
        'domain-api': 'generation.task.domainApi',
        'api-client': 'generation.task.apiClient',
        screens: 'generation.task.screens',
        integrate: 'generation.task.integrate',
        verify: 'generation.task.verify',
    };
    if (exact[value]) return t(exact[value]);
    const repair = value.match(/^repair-(\d+)$/);
    if (repair) return `${t('generation.task.repair')} ${repair[1]}`;
    const verifyRepair = value.match(/^verify-repair-(\d+)$/);
    if (verifyRepair)
        return `${t('generation.task.verifyRepair')} ${verifyRepair[1]}`;
    return value;
}
function platformLabel(value: string) {
    return value === 'responsive-web'
        ? t('generation.platform.responsiveWeb')
        : value;
}
function applicationFamilyLabel(value: string) {
    return value === 'business-web'
        ? t('generation.applicationFamily.businessWeb')
        : value;
}
function taskNeedsAttention(run: Run, task: Task) {
    if (['queued', 'running', 'processing', 'waiting'].includes(task.status))
        return true;

    return run.status === 'failed' && task.status === 'failed';
}
function runProgress(run: Run): number {
    if (run.status === 'completed') return 100;
    if (!run.tasks.length) {
        return ['planned', 'queued', 'waiting', 'running'].includes(run.status)
            ? 2
            : 0;
    }

    const completed = run.tasks.filter((task) =>
        ['completed', 'succeeded', 'skipped'].includes(task.status),
    ).length;
    const active = run.tasks.some((task) =>
        ['queued', 'running', 'processing', 'waiting'].includes(task.status),
    );
    const started = completed > 0 || active || run.status !== 'planned';
    const taskUnits = completed + (active ? 0.5 : 0);
    const calculated = Math.round((taskUnits / run.tasks.length) * 100);

    // A queued/running job has already been accepted, so avoid the misleading
    // 0% state. Keep 100% reserved for a run the backend marked completed.
    return started ? Math.min(99, Math.max(2, calculated)) : 0;
}
function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}
async function load(): Promise<void> {
    try {
        const [presetResponse, runsResponse, regenerationResponse] =
            await Promise.all([
                fetch(`/api/projects/${project.id}/presets`, {
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                }),
                fetch(`/api/projects/${project.id}/generation-runs`, {
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                }),
                fetch(`/api/projects/${project.id}/regeneration-runs`, {
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                }),
            ]);
        if (!presetResponse.ok || !runsResponse.ok || !regenerationResponse.ok)
            throw new Error('Could not load generation state');
        preset.value = (await presetResponse.json()).data[0];
        runs.value = (await runsResponse.json()).data;
        const regenerationData = (await regenerationResponse.json()).data;
        regenerations.value = regenerationData.regenerations;
        impacts.value = regenerationData.impacts;
    } catch (value) {
        error.value =
            value instanceof Error ? value.message : 'Could not load presets';
    } finally {
        loading.value = false;
    }
}
async function loadAttemptLog(
    run: Run,
    attempt: Attempt,
    event: Event,
): Promise<void> {
    const details = event.currentTarget as HTMLDetailsElement | null;
    if (!details?.open || attempt.log_loaded || attempt.log_loading) return;
    attempt.log_loading = true;
    attempt.log_error = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/generation-runs/${run.id}/attempts/${attempt.id}`,
            { headers: { Accept: 'application/json' } },
        );
        if (!response.ok) throw new Error(t('generation.attemptLogFailed'));
        const data = (await response.json()).data;
        attempt.redacted_log = data.redacted_log;
        attempt.failure = data.failure;
        attempt.log_loaded = true;
    } catch (value) {
        attempt.log_error =
            value instanceof Error
                ? value.message
                : t('generation.attemptLogFailed');
    } finally {
        attempt.log_loading = false;
    }
}
async function startPreview(run: Run): Promise<void> {
    activeAction.value = `preview:${run.id}`;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/generation-runs/${run.id}/preview`,
            {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            },
        );
        if (!response.ok) throw new Error(t('generation.previewStartFailed'));
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error
                ? value.message
                : t('generation.previewStartFailed');
    } finally {
        activeAction.value = '';
    }
}
async function stopPreview(run: Run): Promise<void> {
    if (!run.preview.id) return;
    activeAction.value = `stop-preview:${run.id}`;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/generation-runs/${run.id}/previews/${run.preview.id}/stop`,
            {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            },
        );
        if (!response.ok) throw new Error(t('generation.previewStopFailed'));
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error
                ? value.message
                : t('generation.previewStopFailed');
    } finally {
        activeAction.value = '';
    }
}
async function cancel(run: Run): Promise<void> {
    cancelling.value = run.id;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/generation-runs/${run.id}/cancel`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
            },
        );
        if (!response.ok) throw new Error('Could not cancel generation run');
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error ? value.message : 'Could not cancel run';
    } finally {
        cancelling.value = null;
    }
}
async function retry(run: Run): Promise<void> {
    activeAction.value = `retry:${run.id}`;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/generation-runs/${run.id}/retry`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
            },
        );
        if (!response.ok) throw new Error(t('generation.retryFailed'));
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error
                ? value.message
                : t('generation.retryFailed');
    } finally {
        activeAction.value = '';
    }
}
async function startGeneration(): Promise<void> {
    generating.value = true;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/generation-runs`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ idempotency_key: crypto.randomUUID() }),
            },
        );
        if (!response.ok) {
            const body = await response.json().catch(() => null);
            const details = body?.error?.details ?? body?.errors;
            const validation = details
                ? Object.values(details).flat().join(' ')
                : null;
            throw new Error(
                validation ||
                    body?.error?.message ||
                    body?.message ||
                    t('generation.startFailed'),
            );
        }
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error
                ? value.message
                : t('generation.startFailed');
    } finally {
        generating.value = false;
    }
}
async function browse(run: Run): Promise<void> {
    activeAction.value = `browse:${run.id}`;
    error.value = '';
    const response = await fetch(
        `/api/projects/${project.id}/generation-runs/${run.id}/source`,
        { headers: { Accept: 'application/json' } },
    );
    if (!response.ok) {
        error.value = 'Could not load source files';
        activeAction.value = '';
        return;
    }
    sourceRun.value = run.id;
    sourceFiles.value = (await response.json()).data.files;
    sourcePath.value = '';
    sourceContent.value = '';
    activeAction.value = '';
}
async function readSource(run: Run, path: string): Promise<void> {
    activeAction.value = `file:${path}`;
    const response = await fetch(
        `/api/projects/${project.id}/generation-runs/${run.id}/source?path=${encodeURIComponent(path)}`,
        { headers: { Accept: 'application/json' } },
    );
    if (!response.ok) {
        activeAction.value = '';
        return;
    }
    const data = (await response.json()).data;
    sourcePath.value = data.path;
    sourceContent.value = data.content;
    activeAction.value = '';
}
async function createExport(run: Run): Promise<void> {
    exporting.value = run.id;
    const response = await fetch(
        `/api/projects/${project.id}/generation-runs/${run.id}/exports`,
        {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({ document_artifact_ids: [] }),
        },
    );
    if (response.ok) await load();
    else error.value = 'Could not create source export';
    exporting.value = null;
}
async function compare(
    regeneration: Regeneration,
    path: string,
): Promise<void> {
    activeAction.value = `compare:${regeneration.id}:${path}`;
    const sides = ['base', 'current', 'candidate'] as const;
    const responses = await Promise.all(
        sides.map((side) =>
            fetch(
                `/api/projects/${project.id}/regeneration-runs/${regeneration.id}/file?side=${side}&path=${encodeURIComponent(path)}`,
                { headers: { Accept: 'application/json' } },
            ),
        ),
    );
    diffPath.value = path;
    diff.value = { base: null, current: null, candidate: null };
    for (let index = 0; index < sides.length; index++) {
        if (responses[index].ok)
            diff.value[sides[index]] = (
                await responses[index].json()
            ).data.content;
    }
    activeAction.value = '';
}
async function resolveConflict(
    regeneration: Regeneration,
    conflict: Conflict,
    resolution: 'current' | 'candidate' | 'delete',
): Promise<void> {
    activeAction.value = `resolve:${conflict.id}`;
    const response = await fetch(
        `/api/projects/${project.id}/regeneration-runs/${regeneration.id}/conflicts/${conflict.id}`,
        {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({
                comparison_hash: regeneration.comparison_hash,
                resolution,
            }),
        },
    );
    if (response.ok) await load();
    else error.value = 'Conflict resolution was rejected as stale or invalid';
    activeAction.value = '';
}
async function verifyRegeneration(regeneration: Regeneration): Promise<void> {
    activeAction.value = `verify-regeneration:${regeneration.id}`;
    error.value = '';
    try {
        const response = await fetch(
            `/api/projects/${project.id}/regeneration-runs/${regeneration.id}/verify`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
            },
        );
        if (!response.ok)
            throw new Error(t('generation.regenerationVerifyFailed'));
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error
                ? value.message
                : t('generation.regenerationVerifyFailed');
    } finally {
        activeAction.value = '';
    }
}
function selectEditedArchive(event: Event): void {
    editedArchive.value =
        (event.target as HTMLInputElement).files?.item(0) ?? null;
}
async function startRegeneration(): Promise<void> {
    const baseline = runs.value
        .flatMap((run) =>
            run.artifacts.map((artifact) => ({ ...artifact, run })),
        )
        .find((artifact) => artifact.id === baselineArtifactId.value);
    const candidate = runs.value
        .flatMap((run) =>
            run.artifacts.map((artifact) => ({ ...artifact, run })),
        )
        .find((artifact) => artifact.id === candidateArtifactId.value);
    if (!baseline || !candidate || !editedArchive.value) return;
    activeAction.value = 'start-regeneration';
    error.value = '';
    try {
        const form = new FormData();
        form.append('baseline_export_artifact_id', baseline.id);
        form.append('archive', editedArchive.value);
        const imported = await fetch(
            `/api/projects/${project.id}/generation-runs/${baseline.run.id}/imports`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: form,
            },
        );
        if (!imported.ok)
            throw new Error(t('generation.regenerationImportFailed'));
        const generationImportId = (await imported.json()).data.id;
        const response = await fetch(
            `/api/projects/${project.id}/regeneration-runs`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    baseline_export_artifact_id: baseline.id,
                    generation_import_id: generationImportId,
                    candidate_artifact_id: candidate.id,
                    target_snapshot_id: candidate.run.specification_snapshot_id,
                }),
            },
        );
        if (!response.ok)
            throw new Error(t('generation.regenerationStartFailed'));
        editedArchive.value = null;
        await refreshNow();
    } catch (value) {
        error.value =
            value instanceof Error
                ? value.message
                : t('generation.regenerationStartFailed');
    } finally {
        activeAction.value = '';
    }
}
const { lastUpdatedAt, refreshNow } = useLivePolling(load, {
    active: () => processActive.value,
});
</script>
<template>
    <section aria-labelledby="generation-heading" class="space-y-5">
        <div>
            <h2 id="generation-heading" class="text-2xl font-semibold">
                {{ t('generation.preset') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('generation.help') }}
            </p>
        </div>
        <LiveProcessStatus
            :active="processActive"
            :label="t('process.inProgress')"
            :last-updated-at="lastUpdatedAt"
        />
        <p v-if="loading" role="status">{{ t('generation.loading') }}</p>
        <p v-else-if="error" role="alert" class="text-red-700">{{ error }}</p>
        <div v-else-if="preset" class="space-y-4 rounded-lg border p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="font-semibold">
                        {{ preset.display_name }}
                        <span class="font-normal">v{{ preset.version }}</span>
                    </h3>
                    <p class="font-mono text-xs text-muted-foreground">
                        {{ preset.id }}
                    </p>
                    <p class="text-sm">
                        {{ applicationFamilyLabel(preset.application_family) }}
                        ·
                        {{ preset.platforms.map(platformLabel).join(', ') }} ·
                        {{ preset.languages.join(' / ') }}
                    </p>
                </div>
                <span
                    :class="
                        preset.ordinary_generation_enabled
                            ? 'bg-emerald-100 text-emerald-900'
                            : 'bg-amber-100 text-amber-900'
                    "
                    class="rounded-full px-3 py-1 text-xs font-semibold"
                    >{{ statusLabel(preset.lifecycle) }}</span
                >
            </div>
            <p
                v-if="!preset.ordinary_generation_enabled"
                role="status"
                class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950"
            >
                {{ t('generation.disabled') }}
                {{ statusLabel(preset.verification_status) }}.
            </p>
            <dl class="grid gap-2 sm:grid-cols-2">
                <template
                    v-for="(state, name) in preset.capabilities"
                    :key="name"
                    ><div class="rounded border p-3">
                        <dt class="font-medium">
                            {{ translatedValue(name, capabilityKeys) }}
                        </dt>
                        <dd
                            :class="
                                state === 'unsupported'
                                    ? 'text-red-700'
                                    : state === 'ai_task_required'
                                      ? 'text-amber-700'
                                      : 'text-emerald-700'
                            "
                            class="text-sm"
                        >
                            {{ translatedValue(state, capabilityStateKeys) }}
                        </dd>
                    </div></template
                >
            </dl>
            <button
                v-if="preset.ordinary_generation_enabled"
                type="button"
                class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                :disabled="interactionLocked"
                @click="startGeneration"
            >
                <LoaderCircle
                    v-if="generating"
                    class="mr-2 inline size-4 animate-spin"
                />
                {{
                    generating
                        ? t('generation.starting')
                        : t('generation.start')
                }}
            </button>
        </div>
        <div v-if="!loading && !error" class="space-y-3">
            <h3 class="text-lg font-semibold">{{ t('generation.runs') }}</h3>
            <p v-if="runs.length === 0" class="text-sm text-muted-foreground">
                {{ t('generation.noRuns') }}
            </p>
            <article
                v-for="run in runs"
                :key="run.id"
                class="space-y-3 rounded-lg border p-4"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <div>
                        <strong
                            >{{ run.preset_id }}@{{
                                run.preset_version
                            }}</strong
                        >
                        <p class="font-mono text-xs break-all">
                            {{ run.manifest_hash }}
                        </p>
                        <p class="text-xs break-all">
                            {{ t('generation.specification') }}
                            {{ run.specification_snapshot_id }} ·
                            {{ run.snapshot_hash }}
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="capitalize">
                            {{ statusLabel(run.status) }}
                            <template
                                v-if="
                                    ![
                                        'completed',
                                        'failed',
                                        'cancelled',
                                        'canceled',
                                    ].includes(run.status)
                                "
                            >
                                · {{ runProgress(run) }}%
                            </template>
                        </span>
                        <button
                            v-if="run.status === 'failed'"
                            type="button"
                            class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                            :disabled="interactionLocked"
                            @click="retry(run)"
                        >
                            <LoaderCircle
                                v-if="activeAction === `retry:${run.id}`"
                                class="mr-1 inline size-3 animate-spin"
                            />
                            {{
                                activeAction === `retry:${run.id}`
                                    ? t('generation.retrying')
                                    : t('common.retry')
                            }}
                        </button>
                        <button
                            v-if="
                                !['completed', 'cancelled'].includes(
                                    run.status,
                                ) && run.status !== 'failed'
                            "
                            type="button"
                            class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                            :disabled="cancelling === run.id"
                            @click="cancel(run)"
                        >
                            <LoaderCircle
                                v-if="cancelling === run.id"
                                class="mr-1 inline size-3 animate-spin"
                            />
                            {{
                                cancelling === run.id
                                    ? t('generation.cancelling')
                                    : t('common.cancel')
                            }}
                        </button>
                    </div>
                </div>
                <p class="text-xs">
                    {{ t('generation.steps') }}
                    {{ run.budgets.steps.join('/') }} ·
                    {{ t('generation.seconds') }}
                    {{ run.budgets.seconds.join('/') }} ·
                    {{ t('generation.tokens') }}
                    {{ run.budgets.tokens.join('/') }}
                </p>
                <div
                    v-if="
                        ![
                            'completed',
                            'failed',
                            'cancelled',
                            'canceled',
                        ].includes(run.status)
                    "
                    class="h-1.5 overflow-hidden rounded bg-muted"
                    role="progressbar"
                    :aria-valuenow="runProgress(run)"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div
                        class="h-full bg-blue-600 transition-all duration-500"
                        :style="{ width: `${runProgress(run)}%` }"
                    />
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                        :disabled="activeAction === `browse:${run.id}`"
                        @click="browse(run)"
                    >
                        <LoaderCircle
                            v-if="activeAction === `browse:${run.id}`"
                            class="mr-1 inline size-3 animate-spin"
                        />
                        {{ t('generation.browse') }}
                    </button>
                    <button
                        type="button"
                        class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                        :disabled="exporting === run.id"
                        @click="createExport(run)"
                    >
                        <LoaderCircle
                            v-if="exporting === run.id"
                            class="mr-1 inline size-3 animate-spin"
                        />
                        {{
                            exporting === run.id
                                ? t('generation.exporting')
                                : t('generation.createZip')
                        }}
                    </button>
                    <button
                        v-if="
                            [
                                'available',
                                'expired',
                                'failed',
                                'stopped',
                            ].includes(run.preview.status)
                        "
                        type="button"
                        class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                        :disabled="interactionLocked"
                        @click="startPreview(run)"
                    >
                        <LoaderCircle
                            v-if="activeAction === `preview:${run.id}`"
                            class="mr-1 inline size-3 animate-spin"
                        />
                        {{
                            activeAction === `preview:${run.id}`
                                ? t('generation.previewStarting')
                                : t('generation.previewStart')
                        }}
                    </button>
                    <span
                        v-else-if="run.preview.status === 'provisioning'"
                        role="status"
                        class="rounded bg-blue-50 px-3 py-1 text-xs text-blue-900"
                    >
                        <LoaderCircle
                            class="mr-1 inline size-3 animate-spin"
                        />{{ t('generation.previewProvisioning') }}
                    </span>
                    <a
                        v-else-if="
                            run.preview.status === 'active' && run.preview.url
                        "
                        :href="run.preview.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded bg-emerald-100 px-3 py-1 text-xs text-emerald-950 underline"
                    >
                        {{ t('generation.previewOpen') }}
                    </a>
                    <button
                        v-if="
                            ['active', 'provisioning'].includes(
                                run.preview.status,
                            )
                        "
                        type="button"
                        class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                        :disabled="activeAction === `stop-preview:${run.id}`"
                        @click="stopPreview(run)"
                    >
                        <LoaderCircle
                            v-if="activeAction === `stop-preview:${run.id}`"
                            class="mr-1 inline size-3 animate-spin"
                        />{{ t('generation.previewStop') }}
                    </button>
                    <span
                        v-if="
                            run.preview.status === 'active' &&
                            run.preview.credentials
                        "
                        class="rounded bg-slate-50 px-3 py-1 text-xs text-slate-900"
                    >
                        {{ t('generation.previewCredentials') }}:
                        <code>{{ run.preview.credentials.email }}</code> /
                        <code>{{ run.preview.credentials.password }}</code>
                    </span>
                    <span
                        v-if="run.preview.status === 'failed'"
                        class="max-w-full rounded bg-red-50 px-3 py-1 text-xs text-red-900"
                    >
                        {{
                            run.preview.failure?.message ||
                            t('generation.previewStartFailed')
                        }}
                        <span
                            v-if="run.preview.failure?.diagnostic"
                            class="mt-1 block font-mono text-[11px] break-words"
                            >{{ run.preview.failure.diagnostic }}</span
                        >
                    </span>
                </div>
                <ol class="space-y-2">
                    <li
                        v-for="task in run.tasks"
                        :key="task.id"
                        class="rounded border"
                    >
                        <details
                            :open="taskNeedsAttention(run, task)"
                            class="group"
                        >
                            <summary
                                class="flex cursor-pointer list-none items-center justify-between gap-3 p-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span class="min-w-0">
                                    <span class="block font-medium">{{
                                        taskLabel(task.key)
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ task.attempts.length }}
                                        {{ t('generation.attempts') }}</span
                                    >
                                </span>
                                <span
                                    class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                                    >{{ statusLabel(task.status) }}</span
                                >
                            </summary>
                            <div class="space-y-2 border-t px-3 py-3">
                                <p class="sr-only">
                                    {{ t('generation.taskDetails') }}
                                </p>
                                <p class="text-xs">
                                    {{ t('generation.dependsOn') }}:
                                    {{
                                        task.depends_on
                                            .map(taskLabel)
                                            .join(', ') || t('documents.none')
                                    }}
                                </p>
                                <p class="text-xs break-words">
                                    {{ t('documents.requirements') }}:
                                    {{
                                        task.requirement_ids.join(', ') ||
                                        t('documents.none')
                                    }}
                                </p>
                                <details
                                    v-for="attempt in task.attempts"
                                    :key="attempt.id"
                                    class="rounded border px-3 py-2 text-sm"
                                    @toggle="
                                        loadAttemptLog(run, attempt, $event)
                                    "
                                >
                                    <summary class="cursor-pointer">
                                        {{ t('generation.attempt') }}
                                        {{ attempt.attempt }} ·
                                        {{ statusLabel(attempt.status) }} ·
                                        {{ t('generation.cost') }}
                                        {{
                                            translatedValue(
                                                attempt.cost_status,
                                                costKeys,
                                            )
                                        }}
                                    </summary>
                                    <p
                                        v-if="attempt.log_loading"
                                        class="mt-2 flex items-center gap-2 text-xs text-muted-foreground"
                                    >
                                        <LoaderCircle
                                            class="size-3 animate-spin"
                                        />
                                        {{ t('generation.loadingAttemptLog') }}
                                    </p>
                                    <p
                                        v-else-if="attempt.log_error"
                                        class="mt-2 text-xs text-red-700"
                                        role="alert"
                                    >
                                        {{ attempt.log_error }}
                                    </p>
                                    <pre
                                        v-else-if="attempt.log_loaded"
                                        class="mt-2 max-h-48 overflow-auto text-xs whitespace-pre-wrap"
                                        >{{
                                            JSON.stringify(
                                                {
                                                    log: attempt.redacted_log,
                                                    failure: attempt.failure,
                                                },
                                                null,
                                                2,
                                            )
                                        }}</pre>
                                </details>
                            </div>
                        </details>
                    </li>
                </ol>
                <ul v-if="run.artifacts.length" class="space-y-1 text-sm">
                    <li v-for="artifact in run.artifacts" :key="artifact.id">
                        <a
                            class="underline"
                            :href="`/api/projects/${project.id}/generation-runs/${run.id}/artifacts/${artifact.id}`"
                        >
                            {{ t('generation.download') }}
                            {{ translatedValue(artifact.kind, artifactKeys) }}
                            ({{ statusLabel(artifact.status) }})
                        </a>
                    </li>
                </ul>
                <div
                    v-if="sourceRun === run.id"
                    class="grid gap-3 rounded border p-3 lg:grid-cols-[18rem_1fr]"
                >
                    <ul class="max-h-80 overflow-auto text-xs">
                        <li v-for="file in sourceFiles" :key="file.path">
                            <button
                                type="button"
                                class="w-full truncate py-1 text-left underline disabled:opacity-50"
                                :disabled="activeAction === `file:${file.path}`"
                                :title="file.path"
                                @click="readSource(run, file.path)"
                            >
                                <LoaderCircle
                                    v-if="activeAction === `file:${file.path}`"
                                    class="mr-1 inline size-3 animate-spin"
                                />
                                {{ file.path }}
                            </button>
                        </li>
                    </ul>
                    <div class="min-w-0">
                        <strong class="text-xs break-all">{{
                            sourcePath || t('generation.selectFile')
                        }}</strong>
                        <pre
                            class="mt-2 max-h-96 overflow-auto rounded bg-muted p-3 text-xs whitespace-pre-wrap"
                            >{{ sourceContent }}</pre>
                    </div>
                </div>
            </article>
        </div>
        <section
            v-if="!loading && !error"
            class="space-y-3"
            aria-labelledby="regeneration-heading"
        >
            <h3 id="regeneration-heading" class="text-lg font-semibold">
                {{ t('generation.review') }}
            </h3>
            <form
                class="grid gap-3 rounded border p-4 md:grid-cols-2"
                @submit.prevent="startRegeneration"
            >
                <p class="text-sm text-muted-foreground md:col-span-2">
                    {{ t('generation.regenerationHelp') }}
                </p>
                <label class="space-y-1 text-sm">
                    <span>{{ t('generation.regenerationBaseline') }}</span>
                    <select
                        v-model="baselineArtifactId"
                        required
                        class="w-full rounded border bg-background px-3 py-2"
                    >
                        <option value="" disabled>
                            {{ t('generation.regenerationChooseBaseline') }}
                        </option>
                        <template v-for="run in runs" :key="run.id">
                            <option
                                v-for="artifact in run.artifacts.filter(
                                    (item) =>
                                        item.kind === 'source-export' &&
                                        item.status === 'verified',
                                )"
                                :key="artifact.id"
                                :value="artifact.id"
                            >
                                {{ run.id }} · {{ artifact.id }}
                            </option>
                        </template>
                    </select>
                </label>
                <label class="space-y-1 text-sm">
                    <span>{{ t('generation.regenerationCandidate') }}</span>
                    <select
                        v-model="candidateArtifactId"
                        required
                        class="w-full rounded border bg-background px-3 py-2"
                    >
                        <option value="" disabled>
                            {{ t('generation.regenerationChooseCandidate') }}
                        </option>
                        <template v-for="run in runs" :key="run.id">
                            <option
                                v-for="artifact in run.artifacts.filter(
                                    (item) => item.kind === 'base-source',
                                )"
                                :key="artifact.id"
                                :value="artifact.id"
                            >
                                {{ run.specification_snapshot_id }} ·
                                {{ artifact.id }}
                            </option>
                        </template>
                    </select>
                </label>
                <label class="space-y-1 text-sm md:col-span-2">
                    <span>{{ t('generation.regenerationEditedZip') }}</span>
                    <input
                        type="file"
                        required
                        accept=".zip,application/zip"
                        class="block w-full rounded border p-2"
                        @change="selectEditedArchive"
                    />
                </label>
                <button
                    type="submit"
                    class="w-fit rounded border px-3 py-2 text-sm disabled:opacity-50 md:col-span-2"
                    :disabled="
                        !baselineArtifactId ||
                        !candidateArtifactId ||
                        !editedArchive ||
                        interactionLocked
                    "
                >
                    <LoaderCircle
                        v-if="activeAction === 'start-regeneration'"
                        class="mr-1 inline size-4 animate-spin"
                    />
                    {{ t('generation.regenerationStart') }}
                </button>
            </form>
            <p
                v-if="regenerations.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('generation.noComparison') }}
            </p>
            <article
                v-for="impact in impacts"
                :key="impact.id"
                class="rounded border p-3 text-sm"
            >
                <strong>{{ t('generation.requirementImpact') }}</strong>
                <p>
                    {{ t('generation.added') }}
                    {{ impact.analysis.requirements.added.length }} ·
                    {{ t('generation.changed') }}
                    {{ impact.analysis.requirements.changed.length }} ·
                    {{ t('generation.removed') }}
                    {{ impact.analysis.requirements.removed.length }}
                </p>
                <p
                    v-if="impact.analysis.unknown_impact_requirement_ids.length"
                    class="text-amber-800"
                >
                    {{ t('generation.unknownImpact') }}
                    {{ impact.analysis.conservative_review_scope.join(', ') }}
                </p>
            </article>
            <article
                v-for="regeneration in regenerations"
                :key="regeneration.id"
                class="space-y-3 rounded border p-4"
            >
                <p>
                    <strong>{{ statusLabel(regeneration.status) }}</strong> ·
                    {{ regeneration.source_snapshot_id }} →
                    {{ regeneration.target_snapshot_id }}
                </p>
                <p class="font-mono text-xs break-all">
                    {{ t('generation.comparison') }}
                    {{ regeneration.comparison_hash }}
                </p>
                <button
                    v-if="
                        [
                            'awaiting_verification',
                            'verification_failed',
                        ].includes(regeneration.status)
                    "
                    type="button"
                    class="rounded border px-3 py-1 text-xs disabled:opacity-50"
                    :disabled="interactionLocked"
                    @click="verifyRegeneration(regeneration)"
                >
                    <LoaderCircle
                        v-if="
                            activeAction ===
                            `verify-regeneration:${regeneration.id}`
                        "
                        class="mr-1 inline size-3 animate-spin"
                    />
                    {{ t('generation.regenerationVerify') }}
                </button>
                <span
                    v-else-if="
                        ['verification_queued', 'verifying'].includes(
                            regeneration.status,
                        )
                    "
                    role="status"
                    class="rounded bg-blue-50 px-3 py-1 text-xs text-blue-900"
                >
                    <LoaderCircle class="mr-1 inline size-3 animate-spin" />
                    {{ t('generation.regenerationVerifying') }}
                </span>
                <span
                    v-else-if="regeneration.status === 'verified'"
                    class="rounded bg-emerald-50 px-3 py-1 text-xs text-emerald-900"
                    >{{ t('generation.regenerationVerified') }}</span
                >
                <div
                    v-for="conflict in regeneration.conflicts"
                    :key="conflict.id"
                    class="rounded border p-3 text-sm"
                >
                    <button
                        type="button"
                        class="break-all underline disabled:opacity-50"
                        :disabled="
                            activeAction ===
                            `compare:${regeneration.id}:${conflict.path}`
                        "
                        @click="compare(regeneration, conflict.path)"
                    >
                        <LoaderCircle
                            v-if="
                                activeAction ===
                                `compare:${regeneration.id}:${conflict.path}`
                            "
                            class="mr-1 inline size-3 animate-spin"
                        />
                        {{ conflict.path }}
                    </button>
                    <p>
                        {{ conflict.kind.replaceAll('_', ' ') }} ·
                        {{ statusLabel(conflict.status) }}
                        {{ conflict.resolution || '' }}
                    </p>
                    <div
                        v-if="conflict.status === 'unresolved'"
                        class="mt-2 flex gap-2"
                    >
                        <button
                            type="button"
                            class="rounded border px-2 py-1 disabled:opacity-50"
                            :disabled="interactionLocked"
                            @click="
                                resolveConflict(
                                    regeneration,
                                    conflict,
                                    'current',
                                )
                            "
                        >
                            <LoaderCircle
                                v-if="activeAction === `resolve:${conflict.id}`"
                                class="mr-1 inline size-3 animate-spin"
                            />
                            {{ t('generation.keepCurrent') }}
                        </button>
                        <button
                            type="button"
                            class="rounded border px-2 py-1 disabled:opacity-50"
                            :disabled="interactionLocked"
                            @click="
                                resolveConflict(
                                    regeneration,
                                    conflict,
                                    'candidate',
                                )
                            "
                        >
                            {{ t('generation.useCandidate') }}
                        </button>
                        <button
                            type="button"
                            class="rounded border px-2 py-1 disabled:opacity-50"
                            :disabled="interactionLocked"
                            @click="
                                resolveConflict(
                                    regeneration,
                                    conflict,
                                    'delete',
                                )
                            "
                        >
                            {{ t('generation.delete') }}
                        </button>
                    </div>
                </div>
            </article>
            <div v-if="diff" class="space-y-2 rounded border p-3">
                <strong class="break-all">{{ diffPath }}</strong>
                <div class="grid gap-2 lg:grid-cols-3">
                    <div v-for="side in comparisonSides" :key="side">
                        <h4 class="capitalize">{{ side }}</h4>
                        <pre
                            class="max-h-80 overflow-auto rounded bg-muted p-2 text-xs whitespace-pre-wrap"
                            >{{ diff[side] ?? '[deleted or absent]' }}</pre>
                    </div>
                </div>
            </div>
        </section>
    </section>
</template>
