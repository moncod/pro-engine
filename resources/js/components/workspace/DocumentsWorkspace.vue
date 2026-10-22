<script setup lang="ts">
import {
    Download,
    FilePlus2,
    GitCompareArrows,
    History,
    LoaderCircle,
    RefreshCw,
    Save,
    Trash2,
} from '@lucide/vue';
import { computed, inject, ref } from 'vue';
import { RouterLink } from 'vue-router';
import LiveProcessStatus from '@/components/workspace/LiveProcessStatus.vue';
import { useLocale } from '@/composables/useLocale';
import { useLivePolling } from '@/composables/useLivePolling';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';

interface Project {
    id: string;
    name: string;
    status: string;
}
interface DocumentSet {
    id: string;
    version: number;
    language: 'en' | 'km';
    state: 'draft' | 'approved';
    status: string;
    current_content_version: number;
    failure: { code: string } | null;
    progress_percent: number | string | null;
    progress_stage:
        | 'queued'
        | 'preparing'
        | 'translating'
        | 'rendering'
        | 'saving'
        | 'completed'
        | 'failed'
        | 'cancelled';
}
interface Section {
    key: string;
    heading: string;
    body: string;
    requirement_ids: string[];
    provenance: string[];
    provisional: boolean;
}
interface Artifact {
    id: string;
    format: string;
    sha256: string;
    status: string;
}
interface Detail {
    document_set: DocumentSet;
    content_version: {
        id: string;
        version: number;
        content: {
            title: string;
            groups: Array<{ slug: string; title: string; sections: Section[] }>;
            unresolved_questions: string[];
            translation_review: string[];
        };
    };
    artifacts: Artifact[];
    proposals: Array<{ id: string; section_key: string; status: string }>;
}
interface VersionContent {
    title: string;
    groups: Array<{ slug: string; title: string; sections: Section[] }>;
    unresolved_questions: string[];
    translation_review: string[];
}
interface ContentVersionDetail extends ContentVersionSummary {
    content: VersionContent;
}
interface SectionChange {
    key: string;
    heading: string;
    before: string;
    after: string;
    kind: 'added' | 'changed' | 'removed';
}
interface ContentVersionSummary {
    id: string;
    version: number;
    origin: string;
    edit_kind: 'presentation' | 'requirement_change' | null;
    content_hash: string;
    created_at: string;
}

const projectContext = inject<Project>('project');
if (!projectContext) throw new Error('Project workspace context is required.');
const project: Project = projectContext;
const roles = inject<string[]>('currentUserRoles', []);
const { t } = useLocale();
const canEdit = computed(
    () => roles.includes('editor') && project.status !== 'archived',
);
const sets = ref<DocumentSet[]>([]);
const selected = ref<Detail | null>(null);
const versions = ref<ContentVersionSummary[]>([]);
const language = ref<'en' | 'km'>('en');
const state = ref<'draft' | 'approved'>('draft');
const snapshotId = ref('');
const loading = ref(false);
const generating = ref(false);
const savingSection = ref('');
const acting = ref('');
const showingVersions = ref(false);
const loadingVersions = ref(false);
const comparingVersion = ref('');
const comparison = ref<{
    from: ContentVersionDetail;
    to: ContentVersionDetail;
    changes: SectionChange[];
} | null>(null);
const deletingSet = ref(false);
const error = ref('');
const sectionBaselines = ref<Record<string, string>>({});
const documentDirty = computed(() => {
    if (!selected.value) return false;

    return selected.value.content_version.content.groups.some((group) =>
        group.sections.some(
            (section) => section.body !== sectionBaselines.value[section.key],
        ),
    );
});
const { confirmDiscard } = useUnsavedChanges(documentDirty, () =>
    t('common.unsavedChangesWarning'),
);
const processActive = computed(() =>
    sets.value.some((item) => ['queued', 'processing'].includes(item.status)),
);
const activeDocumentSet = computed(() => {
    const selectedId = selected.value?.document_set.id;
    return (
        sets.value.find(
            (item) =>
                item.id === selectedId &&
                ['queued', 'processing'].includes(item.status),
        ) ??
        sets.value.find((item) =>
            ['queued', 'processing'].includes(item.status),
        )
    );
});
const displayedDocumentSet = computed(
    () =>
        activeDocumentSet.value ??
        selected.value?.document_set ??
        sets.value[0] ??
        null,
);
function normalizedProgress(set: DocumentSet): number {
    if (set.status === 'ready' || set.progress_stage === 'completed')
        return 100;
    const stageMinimum = {
        queued: 5,
        preparing: 15,
        translating: 25,
        rendering: 55,
        saving: 80,
        completed: 100,
        failed: 0,
        cancelled: 0,
    }[set.progress_stage];
    const statusMinimum =
        set.status === 'processing' ? 15 : set.status === 'queued' ? 5 : 0;
    const minimum = Math.max(stageMinimum ?? 0, statusMinimum);
    const reported = Number(set.progress_percent);
    if (!Number.isFinite(reported)) return minimum;

    return Math.min(100, Math.max(minimum, reported));
}
const documentProgress = computed(() => {
    const set = displayedDocumentSet.value;
    if (!set) return 0;

    return normalizedProgress(set);
});
function progressLabel(stage: DocumentSet['progress_stage']) {
    const labels = {
        queued: t('documents.progress.queued'),
        preparing: t('documents.progress.preparing'),
        translating: t('documents.progress.translating'),
        rendering: t('documents.progress.rendering'),
        saving: t('documents.progress.saving'),
        completed: t('documents.progress.completed'),
        failed: t('documents.progress.failed'),
        cancelled: t('documents.progress.cancelled'),
    };
    return labels[stage] ?? labels.queued;
}
function changeLabel(kind: SectionChange['kind']): string {
    return {
        added: t('documents.change.added'),
        changed: t('documents.change.changed'),
        removed: t('documents.change.removed'),
    }[kind];
}
function editKindLabel(version: ContentVersionSummary): string {
    if (version.edit_kind === 'presentation')
        return t('documents.editKind.presentation');
    if (version.edit_kind === 'requirement_change')
        return t('documents.editKind.requirementChange');

    return version.origin === 'generated'
        ? t('documents.editKind.generated')
        : t('documents.editKind.manual');
}
const documentProgressLabel = computed(() => {
    const stage = displayedDocumentSet.value?.progress_stage ?? 'queued';
    return `${progressLabel(stage)} · ${documentProgress.value}%`;
});
const interactionLocked = computed(
    () =>
        processActive.value ||
        loading.value ||
        generating.value ||
        acting.value !== '' ||
        savingSection.value !== '' ||
        deletingSet.value,
);
function csrf() {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}
async function api(url: string, init?: RequestInit) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', ...init?.headers },
        ...init,
    });
    const body = await response.json();
    if (!response.ok) throw new Error(body.error?.message ?? 'Request failed.');
    return body.data;
}
async function loadSets() {
    try {
        sets.value = await api(`/api/projects/${project.id}/document-sets`);
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to load documents.';
    }
}
function captureSectionBaselines(detail: Detail): void {
    sectionBaselines.value = Object.fromEntries(
        detail.content_version.content.groups.flatMap((group) =>
            group.sections.map((section) => [section.key, section.body]),
        ),
    );
}
async function openSet(set: DocumentSet, force = false) {
    if (!force && !confirmDiscard()) return;
    loading.value = true;
    error.value = '';
    showingVersions.value = false;
    versions.value = [];
    comparison.value = null;
    try {
        const detail: Detail = await api(
            `/api/projects/${project.id}/document-sets/${set.id}`,
        );
        selected.value = detail;
        captureSectionBaselines(detail);
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to load document version.';
    } finally {
        loading.value = false;
    }
}
async function loadVersions() {
    if (!selected.value) return;
    showingVersions.value = true;
    loadingVersions.value = true;
    error.value = '';
    try {
        versions.value = await api(
            `/api/projects/${project.id}/document-sets/${selected.value.document_set.id}/versions`,
        );
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to load version history.';
    } finally {
        loadingVersions.value = false;
    }
}
function sectionMap(content: VersionContent): Map<string, Section> {
    return new Map(
        content.groups.flatMap((group) =>
            group.sections.map((section) => [section.key, section]),
        ),
    );
}
function changedSections(
    before: VersionContent,
    after: VersionContent,
): SectionChange[] {
    const previous = sectionMap(before);
    const current = sectionMap(after);
    const keys = new Set([...previous.keys(), ...current.keys()]);

    return [...keys].flatMap((key) => {
        const oldSection = previous.get(key);
        const newSection = current.get(key);
        if (oldSection?.body === newSection?.body) return [];
        return [
            {
                key,
                heading: newSection?.heading ?? oldSection?.heading ?? key,
                before: oldSection?.body ?? '',
                after: newSection?.body ?? '',
                kind: !oldSection
                    ? 'added'
                    : !newSection
                      ? 'removed'
                      : 'changed',
            } satisfies SectionChange,
        ];
    });
}
async function compareToCurrent(version: ContentVersionSummary) {
    if (
        !selected.value ||
        version.version === selected.value.content_version.version
    )
        return;
    comparingVersion.value = version.id;
    error.value = '';
    try {
        const [from, to] = await Promise.all([
            api(
                `/api/projects/${project.id}/document-sets/${selected.value.document_set.id}/versions/${version.id}`,
            ) as Promise<ContentVersionDetail>,
            api(
                `/api/projects/${project.id}/document-sets/${selected.value.document_set.id}/versions/${selected.value.content_version.id}`,
            ) as Promise<ContentVersionDetail>,
        ]);
        comparison.value = {
            from,
            to,
            changes: changedSections(from.content, to.content),
        };
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : t('documents.compareFailed');
    } finally {
        comparingVersion.value = '';
    }
}
async function deleteSet() {
    if (!selected.value || !window.confirm(t('documents.deleteConfirm')))
        return;
    deletingSet.value = true;
    error.value = '';
    try {
        await api(
            `/api/projects/${project.id}/document-sets/${selected.value.document_set.id}`,
            {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ confirmation: true }),
            },
        );
        selected.value = null;
        sectionBaselines.value = {};
        versions.value = [];
        comparison.value = null;
        showingVersions.value = false;
        await loadSets();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : t('documents.deleteFailed');
    } finally {
        deletingSet.value = false;
    }
}
async function generate() {
    if (!confirmDiscard()) return;
    loading.value = true;
    generating.value = true;
    error.value = '';
    try {
        const data = await api(`/api/projects/${project.id}/document-sets`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({
                language: language.value,
                state: state.value,
                snapshot_id:
                    state.value === 'approved' ? snapshotId.value : null,
            }),
        });
        await loadSets();
        await openSet(data.document_set, true);
        await refreshNow();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to generate documents.';
    } finally {
        loading.value = false;
        generating.value = false;
    }
}
async function save(
    section: Section,
    changeKind: 'presentation' | 'requirement_change',
) {
    if (!selected.value) return;
    savingSection.value = section.key;
    try {
        await api(
            `/api/projects/${project.id}/document-sets/${selected.value.document_set.id}/sections`,
            {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    section_key: section.key,
                    body: section.body,
                    change_kind: changeKind,
                }),
            },
        );
        await loadSets();
        await openSet(selected.value.document_set, true);
        await refreshNow();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to save document section.';
    } finally {
        savingSection.value = '';
    }
}
async function act(action: 'retry' | 'cancel' | 'regenerate') {
    if (!selected.value) return;
    if (!confirmDiscard()) return;
    acting.value = action;
    try {
        await api(
            `/api/projects/${project.id}/document-sets/${selected.value.document_set.id}/${action}`,
            { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf() } },
        );
        await loadSets();
        await openSet(selected.value.document_set, true);
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : `Unable to ${action}.`;
    } finally {
        acting.value = '';
    }
}
async function refreshState() {
    await loadSets();
    if (!selected.value) return;
    if (documentDirty.value) return;
    const current = sets.value.find(
        (item) => item.id === selected.value?.document_set.id,
    );
    if (!current) {
        selected.value = null;
        sectionBaselines.value = {};
        return;
    }
    try {
        const detail: Detail = await api(
            `/api/projects/${project.id}/document-sets/${current.id}`,
        );
        selected.value = detail;
        captureSectionBaselines(detail);
        if (showingVersions.value) await loadVersions();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to refresh documents.';
    }
}
const { refreshing, lastUpdatedAt, refreshNow } = useLivePolling(refreshState, {
    active: () => processActive.value,
});
</script>

<template>
    <div class="grid gap-5 xl:grid-cols-[330px_minmax(0,1fr)]">
        <aside class="h-fit rounded-xl border bg-card p-5 shadow-sm">
            <h2 class="text-xl font-semibold">{{ t('documents.title') }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ t('documents.help') }}
            </p>
            <form class="mt-5 space-y-3" @submit.prevent="generate">
                <label class="block text-sm font-medium"
                    >{{ t('documents.language')
                    }}<select
                        v-model="language"
                        class="mt-1 w-full rounded-md border bg-background p-2"
                    >
                        <option value="en">English</option>
                        <option value="km">ខ្មែរ</option>
                    </select></label
                >
                <label class="block text-sm font-medium"
                    >{{ t('documents.state')
                    }}<select
                        v-model="state"
                        class="mt-1 w-full rounded-md border bg-background p-2"
                    >
                        <option value="draft">
                            {{ t('documents.draft') }}
                        </option>
                        <option value="approved">
                            {{ t('documents.approved') }}
                        </option>
                    </select></label
                >
                <label
                    v-if="state === 'approved'"
                    class="block text-sm font-medium"
                    >{{ t('documents.snapshotId')
                    }}<input
                        v-model="snapshotId"
                        required
                        class="mt-1 w-full rounded-md border bg-background p-2"
                /></label>
                <button
                    :disabled="
                        interactionLocked || project.status === 'archived'
                    "
                    class="flex w-full items-center justify-center gap-2 rounded-md bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-40"
                >
                    <LoaderCircle
                        v-if="generating"
                        class="size-4 animate-spin"
                    />
                    <FilePlus2 v-else class="size-4" />{{
                        generating
                            ? t('common.loading')
                            : t('documents.generate')
                    }}
                </button>
            </form>
            <LiveProcessStatus
                class="mt-4"
                :active="processActive"
                :label="documentProgressLabel"
                :progress="documentProgress"
                :last-updated-at="lastUpdatedAt"
            />
            <p
                v-if="error"
                class="mt-4 rounded-md bg-red-500/10 p-3 text-sm text-red-700"
            >
                {{ error }}
            </p>
            <div class="mt-5 space-y-2">
                <button
                    v-for="item in sets"
                    :key="item.id"
                    class="w-full rounded-lg border p-3 text-left"
                    :class="{
                        'border-emerald-600':
                            selected?.document_set.id === item.id,
                    }"
                    :disabled="loading || acting !== ''"
                    @click="openSet(item)"
                >
                    <span class="block font-medium"
                        >{{ item.language.toUpperCase() }} v{{ item.version }} ·
                        {{ item.state }}</span
                    ><span class="text-xs text-muted-foreground"
                        >content v{{ item.current_content_version }} ·
                        {{ item.status }}</span
                    >
                    <div
                        v-if="['queued', 'processing'].includes(item.status)"
                        class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="normalizedProgress(item)"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="h-full rounded-full bg-blue-600 transition-[width] duration-500"
                            :style="{ width: `${normalizedProgress(item)}%` }"
                        />
                    </div>
                </button>
            </div>
        </aside>
        <section class="rounded-xl border bg-card p-5 shadow-sm">
            <p v-if="loading" class="text-sm text-muted-foreground">
                {{ t('common.loading') }}
            </p>
            <template v-else-if="selected">
                <p
                    v-if="documentDirty"
                    role="status"
                    class="mb-4 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    {{ t('common.unsavedChanges') }}
                </p>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-semibold">
                            {{ selected.content_version.content.title }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ selected.document_set.state.toUpperCase() }} ·
                            content v{{ selected.content_version.version }} ·
                            {{ selected.document_set.status }}
                        </p>
                        <p
                            v-if="
                                ['queued', 'processing'].includes(
                                    selected.document_set.status,
                                )
                            "
                            class="mt-1 text-sm font-medium text-blue-700"
                        >
                            {{
                                progressLabel(
                                    selected.document_set.progress_stage,
                                )
                            }}
                            · {{ normalizedProgress(selected.document_set) }}%
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <button
                            class="flex items-center gap-1 rounded-md border px-3 py-2 text-sm"
                            :disabled="loadingVersions || interactionLocked"
                            @click="loadVersions"
                        >
                            <LoaderCircle
                                v-if="loadingVersions"
                                class="size-4 animate-spin"
                            />
                            <History v-else class="size-4" />
                            {{ t('documents.versions') }}
                        </button>
                        <button
                            v-if="
                                selected.document_set.status === 'queued' ||
                                selected.document_set.status === 'processing'
                            "
                            class="rounded-md border px-3 py-2 text-sm"
                            :disabled="
                                acting !== '' || project.status === 'archived'
                            "
                            @click="act('cancel')"
                        >
                            <LoaderCircle
                                v-if="acting === 'cancel'"
                                class="mr-1 inline size-4 animate-spin"
                            />
                            {{ t('common.cancel') }}
                        </button>
                        <button
                            v-if="
                                selected.document_set.status === 'failed' ||
                                selected.document_set.status === 'cancelled'
                            "
                            class="rounded-md border px-3 py-2 text-sm"
                            :disabled="
                                interactionLocked ||
                                project.status === 'archived'
                            "
                            @click="act('retry')"
                        >
                            <LoaderCircle
                                v-if="acting === 'retry'"
                                class="mr-1 inline size-4 animate-spin"
                            />
                            {{ t('common.retry') }}
                        </button>
                        <button
                            v-if="selected.document_set.status === 'ready'"
                            class="rounded-md border px-3 py-2 text-sm"
                            :disabled="
                                interactionLocked ||
                                project.status === 'archived'
                            "
                            @click="act('regenerate')"
                        >
                            <LoaderCircle
                                v-if="acting === 'regenerate'"
                                class="mr-1 inline size-4 animate-spin"
                            />
                            {{ t('documents.regenerate') }}
                        </button>
                        <button
                            class="rounded-md border p-2"
                            :aria-label="t('common.refresh')"
                            :disabled="refreshing || loading"
                            @click="refreshNow"
                        >
                            <RefreshCw class="size-4" />
                        </button>
                        <button
                            v-if="canEdit"
                            class="flex items-center gap-1 rounded-md border border-red-300 px-3 py-2 text-sm text-red-700 disabled:opacity-40"
                            :disabled="interactionLocked"
                            @click="deleteSet"
                        >
                            <LoaderCircle
                                v-if="deletingSet"
                                class="size-4 animate-spin"
                            />
                            <Trash2 v-else class="size-4" />
                            {{
                                deletingSet
                                    ? t('documents.deleting')
                                    : t('documents.delete')
                            }}
                        </button>
                    </div>
                </div>
                <section
                    v-if="showingVersions"
                    class="mt-4 rounded-lg border bg-muted/30 p-4"
                >
                    <h3 class="font-semibold">{{ t('documents.versions') }}</h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ t('documents.versionsHelp') }}
                    </p>
                    <p
                        v-if="!loadingVersions && !versions.length"
                        class="mt-3 text-sm text-muted-foreground"
                    >
                        {{ t('documents.noVersions') }}
                    </p>
                    <ol v-else class="mt-3 space-y-2">
                        <li
                            v-for="version in versions"
                            :key="version.id"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-md border bg-background px-3 py-2 text-sm"
                        >
                            <span>
                                <span class="font-medium"
                                    >v{{ version.version }} ·
                                    {{ editKindLabel(version) }}</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        new Date(
                                            version.created_at,
                                        ).toLocaleString()
                                    }}
                                    ·
                                    {{
                                        version.content_hash.slice(0, 12)
                                    }}</span
                                >
                            </span>
                            <button
                                v-if="
                                    version.version !==
                                    selected.content_version.version
                                "
                                class="flex items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs font-medium"
                                :disabled="comparingVersion !== ''"
                                @click="compareToCurrent(version)"
                            >
                                <LoaderCircle
                                    v-if="comparingVersion === version.id"
                                    class="size-3.5 animate-spin"
                                />
                                <GitCompareArrows v-else class="size-3.5" />
                                {{ t('documents.compareCurrent') }}
                            </button>
                        </li>
                    </ol>
                </section>
                <section
                    v-if="comparison"
                    class="mt-4 rounded-lg border border-blue-200 bg-blue-50/50 p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">
                                {{ t('documents.comparisonTitle') }}: v{{
                                    comparison.from.version
                                }}
                                → v{{ comparison.to.version }}
                            </h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{
                                    comparison.changes.length
                                        ? `${comparison.changes.length} ${t('documents.changedSections')}`
                                        : t('documents.noChanges')
                                }}
                            </p>
                        </div>
                        <button
                            class="rounded-md border bg-background px-2.5 py-1 text-xs"
                            @click="comparison = null"
                        >
                            {{ t('common.close') }}
                        </button>
                    </div>
                    <div
                        v-for="change in comparison.changes"
                        :key="change.key"
                        class="mt-4 rounded-lg border bg-background p-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="font-medium">{{ change.heading }}</h4>
                            <span
                                class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-800"
                                >{{ changeLabel(change.kind) }}</span
                            >
                        </div>
                        <div class="mt-3 grid gap-3 lg:grid-cols-2">
                            <div>
                                <p
                                    class="text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    {{ t('documents.before') }} · v{{
                                        comparison.from.version
                                    }}
                                </p>
                                <pre
                                    class="mt-1 max-h-72 overflow-auto rounded-md bg-muted/50 p-3 font-sans text-sm whitespace-pre-wrap"
                                    >{{ change.before || '—' }}</pre>
                            </div>
                            <div>
                                <p
                                    class="text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    {{ t('documents.after') }} · v{{
                                        comparison.to.version
                                    }}
                                </p>
                                <pre
                                    class="mt-1 max-h-72 overflow-auto rounded-md bg-muted/50 p-3 font-sans text-sm whitespace-pre-wrap"
                                    >{{ change.after || '—' }}</pre>
                            </div>
                        </div>
                    </div>
                </section>
                <p
                    v-if="
                        selected.content_version.content.unresolved_questions
                            .length
                    "
                    class="mt-4 rounded-md bg-amber-500/10 p-3 text-sm text-amber-800"
                >
                    {{ t('documents.blockers') }}:
                    {{
                        selected.content_version.content.unresolved_questions.join(
                            ' · ',
                        )
                    }}
                </p>
                <div
                    v-if="selected.artifacts.length"
                    class="mt-4 flex flex-wrap gap-2"
                >
                    <a
                        v-for="artifact in selected.artifacts"
                        :key="artifact.id"
                        :href="`/api/projects/${project.id}/document-sets/${selected.document_set.id}/artifacts/${artifact.id}`"
                        class="flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
                        ><Download class="size-4" />{{
                            artifact.format.toUpperCase()
                        }}</a
                    >
                </div>
                <div
                    v-for="group in selected.content_version.content.groups"
                    :key="group.slug"
                    class="mt-7"
                >
                    <h3 class="text-lg font-semibold">{{ group.title }}</h3>
                    <article
                        v-for="section in group.sections"
                        :key="section.key"
                        class="mt-3 rounded-lg border p-4"
                    >
                        <div class="flex justify-between gap-3">
                            <h4 class="font-medium">{{ section.heading }}</h4>
                            <span
                                v-if="section.provisional"
                                class="text-xs font-medium text-amber-700"
                                >{{ t('documents.provisional') }}</span
                            >
                        </div>
                        <textarea
                            v-model="section.body"
                            :disabled="!canEdit || interactionLocked"
                            rows="5"
                            class="mt-3 w-full rounded-md border bg-background p-3 text-sm disabled:opacity-70"
                        />
                        <p class="mt-2 text-xs text-muted-foreground">
                            {{ t('documents.requirements') }}:
                            {{
                                section.requirement_ids.join(', ') ||
                                t('documents.none')
                            }}<br />{{ t('documents.sources') }}:
                            {{
                                section.provenance.join(' · ') ||
                                t('documents.missingEvidence')
                            }}
                        </p>
                        <div v-if="canEdit" class="mt-3 space-y-2">
                            <p
                                v-if="section.requirement_ids.length"
                                class="text-xs text-muted-foreground"
                            >
                                {{ t('documents.editClassificationHelp') }}
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    :disabled="interactionLocked"
                                    class="flex items-center gap-2 rounded-md border px-3 py-1.5 text-sm"
                                    @click="save(section, 'presentation')"
                                >
                                    <LoaderCircle
                                        v-if="savingSection === section.key"
                                        class="size-4 animate-spin"
                                    />
                                    <Save v-else class="size-4" />{{
                                        t('documents.savePresentationEdit')
                                    }}
                                </button>
                                <button
                                    v-if="section.requirement_ids.length"
                                    :disabled="interactionLocked"
                                    class="flex items-center gap-2 rounded-md border border-amber-400 bg-amber-50 px-3 py-1.5 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                                    @click="save(section, 'requirement_change')"
                                >
                                    <Save class="size-4" />{{
                                        t('documents.proposeRequirementChange')
                                    }}
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
                <div
                    v-if="selected.proposals.length"
                    class="mt-6 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    <p>
                        {{
                            t('documents.requirementChangesPending').replace(
                                ':count',
                                String(selected.proposals.length),
                            )
                        }}
                    </p>
                    <RouterLink
                        to="/requirements"
                        class="mt-2 inline-flex rounded-md border border-amber-400 px-3 py-1.5 font-medium hover:bg-amber-100 dark:hover:bg-amber-900/40"
                    >
                        {{ t('documents.reviewRequirements') }}
                    </RouterLink>
                </div>
            </template>
            <p v-else class="py-12 text-center text-sm text-muted-foreground">
                {{ t('documents.select') }}
            </p>
        </section>
    </div>
</template>
