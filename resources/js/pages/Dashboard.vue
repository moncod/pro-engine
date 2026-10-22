<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CheckCircle2,
    CircleDashed,
    FileCheck2,
    FileUp,
    FolderPlus,
    LoaderCircle,
    Search,
    Sparkles,
    TriangleAlert,
    Workflow,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';
import { dashboard } from '@/routes';

interface Workspace {
    id: string;
    name: string;
}
interface Project {
    id: string;
    workspace_id: string;
    name: string;
    description: string | null;
    status: string;
    draft_version: number;
    updated_at: string;
    workspace: Workspace;
    operational: {
        source_count: number;
        requirement_count: number;
        unresolved_clarifications: number;
        specification_version: number;
        ready_documents: number;
        stale_outputs: number;
        latest_generation_status: string | null;
        verified_applications: number;
        next_action: { key: string; section: string };
    };
}

interface Summary {
    projects_requiring_action: number;
    unresolved_clarifications: number;
    ready_documents: number;
    stale_outputs: number;
    active_generations: number;
    failed_generations: number;
    verified_applications: number;
}

const props = defineProps<{
    workspaces: Workspace[];
    projects: Project[];
    summary: Summary;
}>();
const projects = ref([...props.projects]);
const name = ref('');
const description = ref('');
const busy = ref(false);
const error = ref('');
const selectedWorkspaceId = ref(props.workspaces[0]?.id ?? '');
const search = ref('');
const actionFilter = ref('all');
const sort = ref<'updated_desc' | 'name_asc'>('updated_desc');
const { locale, t } = useLocale();
const visibleProjects = computed(() => {
    const needle = search.value.trim().toLocaleLowerCase();
    return projects.value
        .filter(
            (project) =>
                project.workspace_id === selectedWorkspaceId.value &&
                (!needle ||
                    project.name.toLocaleLowerCase().includes(needle) ||
                    (project.description ?? '')
                        .toLocaleLowerCase()
                        .includes(needle)) &&
                (actionFilter.value === 'all' ||
                    (actionFilter.value === 'attention'
                        ? !['verified', 'archived'].includes(
                              project.operational.next_action.key,
                          )
                        : project.operational.latest_generation_status ===
                          actionFilter.value)),
        )
        .sort((left, right) =>
            sort.value === 'name_asc'
                ? left.name.localeCompare(right.name)
                : Date.parse(right.updated_at) - Date.parse(left.updated_at),
        );
});

function nextActionLabel(key: string): string {
    const labels: Record<string, string> = {
        upload_tor: t('dashboard.action.uploadTor'),
        resolve_clarifications: t('dashboard.action.resolveClarifications'),
        approve_specification: t('dashboard.action.approveSpecification'),
        monitor_progress: t('dashboard.action.monitorProgress'),
        retry_documents: t('dashboard.action.retryDocuments'),
        generate_documents: t('dashboard.action.generateDocuments'),
        retry_generation: t('dashboard.action.retryGeneration'),
        generate_application: t('dashboard.action.generateApplication'),
        review_generation: t('dashboard.action.reviewGeneration'),
        verified: t('dashboard.action.verified'),
        archived: t('dashboard.action.archived'),
    };
    return labels[key] ?? key.replaceAll('_', ' ');
}

function projectStatus(status: string): string {
    const labels: Record<string, string> = {
        draft: t('dashboard.status.draft'),
        active: t('dashboard.status.active'),
        archived: t('dashboard.status.archived'),
    };
    return labels[status] ?? status.replaceAll('_', ' ');
}

function generationStatus(status: string | null): string {
    if (!status) return t('dashboard.notStarted');
    const labels: Record<string, string> = {
        planned: t('dashboard.status.planned'),
        queued: t('dashboard.status.queued'),
        running: t('dashboard.status.running'),
        processing: t('dashboard.status.running'),
        completed: t('dashboard.status.completed'),
        failed: t('dashboard.status.failed'),
        cancelled: t('dashboard.status.cancelled'),
    };
    return labels[status] ?? status.replaceAll('_', ' ');
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Projects', href: dashboard() }] },
});

async function createProject() {
    const workspace = props.workspaces.find(
        (item) => item.id === selectedWorkspaceId.value,
    );
    if (!workspace || !name.value.trim()) return;
    busy.value = true;
    error.value = '';
    const csrf =
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? '';

    try {
        const response = await fetch('/api/projects', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                workspace_id: workspace.id,
                name: name.value,
                description: description.value,
            }),
        });
        const body = await response.json();
        if (!response.ok)
            throw new Error(body.error?.message ?? 'Unable to create project.');
        projects.value.unshift({
            ...body.data,
            workspace,
            operational: {
                source_count: 0,
                requirement_count: 0,
                unresolved_clarifications: 0,
                specification_version: 0,
                ready_documents: 0,
                stale_outputs: 0,
                latest_generation_status: null,
                verified_applications: 0,
                next_action: { key: 'upload_tor', section: 'source' },
            },
        });
        name.value = '';
        description.value = '';
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to create project.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head :title="t('nav.projects')" />
    <div class="flex flex-1 flex-col gap-8 overflow-x-auto p-5 md:p-8">
        <section
            class="overflow-hidden rounded-2xl border bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 p-7 text-white shadow-sm"
        >
            <div class="max-w-3xl">
                <div
                    class="mb-4 inline-flex items-center gap-2 rounded-full border border-emerald-300/20 bg-emerald-300/10 px-3 py-1 text-xs font-medium text-emerald-200"
                >
                    <Sparkles class="size-3.5" /> {{ t('dashboard.badge') }}
                </div>
                <h1 class="text-3xl font-semibold tracking-tight md:text-4xl">
                    {{ t('dashboard.title') }}
                </h1>
                <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">
                    {{ t('dashboard.description') }}
                </p>
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-muted-foreground">{{
                        t('dashboard.needsAction')
                    }}</span>
                    <TriangleAlert class="size-5 text-amber-600" />
                </div>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.projects_requiring_action }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-muted-foreground">{{
                        t('dashboard.readyDocuments')
                    }}</span>
                    <FileCheck2 class="size-5 text-emerald-600" />
                </div>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.ready_documents }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-muted-foreground">{{
                        t('dashboard.activeGeneration')
                    }}</span>
                    <Workflow class="size-5 text-blue-600" />
                </div>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.active_generations }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-muted-foreground">{{
                        t('dashboard.verifiedApps')
                    }}</span>
                    <CheckCircle2 class="size-5 text-emerald-600" />
                </div>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.verified_applications }}
                </p>
            </div>
        </section>

        <section class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div>
                <div class="mb-4 flex items-end justify-between">
                    <div>
                        <p class="text-sm font-medium text-muted-foreground">
                            {{ t('dashboard.workspace') }}
                        </p>
                        <h2 class="text-2xl font-semibold">
                            {{ t('nav.projects') }}
                        </h2>
                    </div>
                    <span
                        class="rounded-full bg-muted px-3 py-1 text-xs font-medium"
                        >{{ visibleProjects.length }}
                        {{ t('dashboard.total') }}</span
                    >
                </div>
                <label
                    v-if="workspaces.length > 1"
                    class="mb-4 block max-w-sm text-sm font-medium"
                    >{{ t('dashboard.activeWorkspace')
                    }}<select
                        v-model="selectedWorkspaceId"
                        class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option
                            v-for="workspace in workspaces"
                            :key="workspace.id"
                            :value="workspace.id"
                        >
                            {{ workspace.name }}
                        </option>
                    </select></label
                >
                <div
                    class="mb-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto]"
                >
                    <label class="relative block">
                        <span class="sr-only">{{ t('dashboard.search') }}</span>
                        <Search
                            class="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                        />
                        <input
                            v-model="search"
                            type="search"
                            class="w-full rounded-md border bg-background py-2 pr-3 pl-9 text-sm"
                            :placeholder="t('dashboard.search')"
                        />
                    </label>
                    <select
                        v-model="actionFilter"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                        :aria-label="t('dashboard.filter')"
                    >
                        <option value="all">
                            {{ t('dashboard.filterAll') }}
                        </option>
                        <option value="attention">
                            {{ t('dashboard.filterAttention') }}
                        </option>
                        <option value="running">
                            {{ t('dashboard.filterRunning') }}
                        </option>
                        <option value="failed">
                            {{ t('dashboard.filterFailed') }}
                        </option>
                        <option value="completed">
                            {{ t('dashboard.filterVerified') }}
                        </option>
                    </select>
                    <select
                        v-model="sort"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                        :aria-label="t('dashboard.sort')"
                    >
                        <option value="updated_desc">
                            {{ t('dashboard.sortUpdated') }}
                        </option>
                        <option value="name_asc">
                            {{ t('dashboard.sortName') }}
                        </option>
                    </select>
                </div>
                <div
                    v-if="visibleProjects.length"
                    class="grid gap-4 md:grid-cols-2"
                >
                    <Link
                        v-for="project in visibleProjects"
                        :key="project.id"
                        :href="`/projects/${project.id}#/${project.operational.next_action.section}`"
                        class="rounded-xl border bg-card p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div
                                class="rounded-lg bg-emerald-500/10 p-2 text-emerald-600"
                            >
                                <FileUp class="size-5" />
                            </div>
                            <span
                                class="rounded-full border px-2.5 py-1 text-xs capitalize"
                                >{{ projectStatus(project.status) }}</span
                            >
                        </div>
                        <h3 class="mt-5 font-semibold">{{ project.name }}</h3>
                        <p
                            class="mt-1 line-clamp-2 min-h-10 text-sm text-muted-foreground"
                        >
                            {{
                                project.description || t('dashboard.noSummary')
                            }}
                        </p>
                        <div
                            class="mt-5 grid grid-cols-2 gap-2 border-t pt-4 text-xs text-muted-foreground"
                        >
                            <span
                                >{{ t('dashboard.specVersion') }}:
                                {{
                                    project.operational.specification_version ||
                                    '—'
                                }}</span
                            >
                            <span
                                >{{ t('dashboard.documentsShort') }}:
                                {{ project.operational.ready_documents }}</span
                            >
                            <span
                                >{{ t('dashboard.requirementsShort') }}:
                                {{
                                    project.operational.requirement_count
                                }}</span
                            >
                            <span
                                >{{ t('dashboard.generationShort') }}:
                                {{
                                    generationStatus(
                                        project.operational
                                            .latest_generation_status,
                                    )
                                }}</span
                            >
                        </div>
                        <div
                            class="mt-4 flex items-center justify-between gap-3 rounded-lg bg-muted/60 px-3 py-2 text-xs"
                        >
                            <span class="font-medium">{{
                                nextActionLabel(
                                    project.operational.next_action.key,
                                )
                            }}</span>
                            <span class="shrink-0 text-muted-foreground">{{
                                new Date(project.updated_at).toLocaleDateString(
                                    locale === 'km' ? 'km-KH' : 'en-US',
                                )
                            }}</span>
                        </div>
                    </Link>
                </div>
                <div
                    v-else
                    class="rounded-xl border border-dashed p-12 text-center"
                >
                    <FolderPlus class="mx-auto size-8 text-muted-foreground" />
                    <h3 class="mt-3 font-medium">
                        {{ t('dashboard.emptyTitle') }}
                    </h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ t('dashboard.emptyDescription') }}
                    </p>
                </div>
            </div>

            <aside class="h-fit rounded-xl border bg-card p-5 shadow-sm">
                <h2 class="font-semibold">
                    {{ t('dashboard.newProject') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('dashboard.newProjectHelp') }}
                </p>
                <form class="mt-5 space-y-4" @submit.prevent="createProject">
                    <label class="block text-sm font-medium"
                        >{{ t('dashboard.projectName')
                        }}<input
                            v-model="name"
                            required
                            maxlength="160"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2 text-sm ring-emerald-500 outline-none focus:ring-2"
                            :placeholder="
                                t('dashboard.projectNamePlaceholder')
                            "
                    /></label>
                    <label class="block text-sm font-medium"
                        >{{ t('dashboard.descriptionLabel')
                        }}<textarea
                            v-model="description"
                            maxlength="2000"
                            rows="3"
                            class="mt-1.5 w-full resize-none rounded-md border bg-background px-3 py-2 text-sm ring-emerald-500 outline-none focus:ring-2"
                            :placeholder="t('dashboard.descriptionPlaceholder')"
                        />
                    </label>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                    <button
                        :disabled="busy || !workspaces.length"
                        class="flex w-full items-center justify-center gap-2 rounded-md bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                    >
                        <LoaderCircle v-if="busy" class="size-4 animate-spin" />
                        <FolderPlus v-else class="size-4" />{{
                            busy
                                ? t('dashboard.creating')
                                : t('dashboard.create')
                        }}
                    </button>
                </form>
                <div class="mt-6 border-t pt-5">
                    <p
                        class="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ t('dashboard.workflow') }}
                    </p>
                    <ol class="space-y-3 text-sm">
                        <li class="flex gap-2">
                            <CheckCircle2
                                class="mt-0.5 size-4 text-emerald-600"
                            />
                            {{ t('dashboard.stepCreate') }}
                        </li>
                        <li class="flex gap-2 text-muted-foreground">
                            <CircleDashed class="mt-0.5 size-4" />
                            {{ t('dashboard.stepUpload') }}
                        </li>
                        <li class="flex gap-2 text-muted-foreground">
                            <CircleDashed class="mt-0.5 size-4" />
                            {{ t('dashboard.stepApprove') }}
                        </li>
                    </ol>
                </div>
            </aside>
        </section>
    </div>
</template>
