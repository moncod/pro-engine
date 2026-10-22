<script setup lang="ts">
import { Download, FileUp, LoaderCircle, RefreshCw, Save } from '@lucide/vue';
import { computed, inject, ref } from 'vue';
import LiveProcessStatus from '@/components/workspace/LiveProcessStatus.vue';
import TopNavigationPresetPreview from '@/components/workspace/TopNavigationPresetPreview.vue';
import { useLocale } from '@/composables/useLocale';
import { useLivePolling } from '@/composables/useLivePolling';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';

interface Project {
    id: string;
    name: string;
    status: string;
}
const props = withDefaults(defineProps<{ mode?: 'source' | 'target' }>(), {
    mode: 'source',
});
interface Source {
    id: string;
    original_name: string;
    media_type: string;
    version: number;
    status: string;
    source_version_id: string;
    byte_size: number;
    failure_code: string | null;
    ai_status: string | null;
    progress_percent: number;
    progress_stage: string;
}
interface Segment {
    id: string;
    position: number;
    kind: string;
    original_text: string;
    corrected_text: string | null;
    anchor_type: string;
    anchor: Record<string, unknown>;
    layout_ambiguous: boolean;
}
type CapabilityState = 'enabled' | 'not_applicable' | 'unsupported' | 'blocked';
type LayoutId =
    | 'top-navigation'
    | 'compact-sidebar'
    | 'business-sidebar'
    | 'sidebar-workspace'
    | 'adaptive-bottom-navigation'
    | 'adaptive-drawer-navigation';
type SurfaceId = 'web_administration' | 'web_portal' | 'flutter_mobile';
interface CapabilityDecision {
    name: string;
    state: CapabilityState;
    reason: string;
    requirement_references: string[];
}
interface GenerationConfiguration {
    standard_profile: { id: string; version: string };
    capabilities: CapabilityDecision[];
    architecture: { style: string; platforms: string[] };
    toolchain: Record<string, string>;
    ui_preset: { id: string; version: string };
    languages: { interface: ['en', 'km']; documents: ['en', 'km'] };
    business_timezone: string;
    authorization: { permission_model: string; data_scope: string };
    financial_policy: Record<string, unknown> | null;
    synchronization_policy: Record<string, unknown> | null;
    required_documentation: string[];
    required_exports: string[];
    approved_deviations: Array<Record<string, unknown>>;
    exclusions: string[];
}
interface SpecDraft {
    overview: string | null;
    objectives: string[];
    actors: Array<{ name: string; permissions: string[] }>;
    entities: Array<{ name: string; table: string }>;
    workflows: Array<{ name: string; description: string }>;
    api_intentions: Array<Record<string, unknown>>;
    stack: {
        selected_preset: string;
        preset_version: string;
        generation_configuration: GenerationConfiguration;
        ui_configuration?: {
            configuration_version: '1.0.0';
            layout: LayoutId;
            primary_color: '#087f5b';
            brand_name: string;
            logo: null;
            branding: { name: string; logo: null };
            navigation: {
                version: '1.0.0';
                surface: 'web_portal' | 'web_administration' | 'flutter_mobile';
                home_destination: {
                    id: 'assets';
                    route: '/assets';
                    labels: { en: string; km: string };
                    visible_to: ['admin', 'staff'];
                };
                primary_items: [];
                utility_actions: [
                    {
                        id: 'language_switcher';
                        visible_to: ['admin', 'staff'];
                    },
                    { id: 'sign_out'; visible_to: ['admin', 'staff'] },
                ];
            };
            appearance: 'light';
            density: 'comfortable';
            languages: ['en', 'km'];
            surfaces: {
                web_administration: {
                    enabled: boolean;
                    target: 'web';
                    preset: {
                        id: 'compact-sidebar' | 'business-sidebar';
                        version: '1.0.0';
                    } | null;
                };
                web_portal: {
                    enabled: boolean;
                    target: 'web';
                    preset: {
                        id: 'top-navigation' | 'sidebar-workspace';
                        version: '1.0.0';
                    } | null;
                };
                flutter_mobile: {
                    enabled: boolean;
                    target: 'mobile';
                    preset: {
                        id:
                            | 'adaptive-bottom-navigation'
                            | 'adaptive-drawer-navigation';
                        version: '1.0.0';
                    } | null;
                };
            };
            recommendation: {
                engine_version: '1.0.0';
                surface: 'web_portal' | 'web_administration' | 'flutter_mobile';
                preset: { id: LayoutId; version: '1.0.0' };
                selection_source: 'recommendation';
                reason_code:
                    | 'verified_compatible_web_layout'
                    | 'verified_compatible_admin_layout'
                    | 'verified_compatible_mobile_layout';
                tor_signals: Array<
                    | 'browser_workflow'
                    | 'multiple_roles'
                    | 'administrative_work'
                    | 'many_workflows'
                >;
                limitations: Array<
                    'admin_layout_unavailable' | 'mobile_layout_unavailable'
                >;
            };
        };
        mandatory_constraints: string[];
    };
    review_status: string;
}

const projectContext = inject<Project>('project');
if (!projectContext) throw new Error('Project workspace context is required.');
const project: Project = projectContext;
const { t } = useLocale();
const sources = ref<Source[]>([]);
const segments = ref<Segment[]>([]);
const selected = ref<Source | null>(null);
const file = ref<File | null>(null);
const uploadProgress = ref(0);
const uploading = ref(false);
const loading = ref(true);
const error = ref('');
const draft = ref<SpecDraft | null>(null);
const draftOverview = ref('');
const draftObjectives = ref('');
const draftPreset = ref('business-web-laravel-vue-pg');
const draftBrandName = ref(project.name);
const draftConstraints = ref('');
const draftGenerationConfiguration = ref<GenerationConfiguration | null>(null);
const savingDraft = ref(false);
const activeAction = ref('');
const previewPage = ref<'dashboard' | 'list' | 'form' | 'detail'>('dashboard');
const previewLanguage = ref<'en' | 'km'>('en');
const previewViewport = ref<'desktop' | 'tablet' | 'phone'>('desktop');
const draftNavigationLabelEn = ref('Assets');
const draftNavigationLabelKm = ref('ទ្រព្យសម្បត្តិ');
const draftBaseline = ref('');
const supportedNavigation = {
    version: '1.0.0',
    surface: 'web_portal',
    home_destination: {
        id: 'assets',
        route: '/assets',
        labels: { en: 'Assets', km: 'ទ្រព្យសម្បត្តិ' },
        visible_to: ['admin', 'staff'],
    },
    primary_items: [],
    utility_actions: [
        { id: 'language_switcher', visible_to: ['admin', 'staff'] },
        { id: 'sign_out', visible_to: ['admin', 'staff'] },
    ],
} as const;
const processActive = computed(() =>
    sources.value.some(
        (source) =>
            ['queued', 'processing'].includes(source.status) ||
            ['queued', 'processing'].includes(source.ai_status ?? ''),
    ),
);
const activeSource = computed(
    () =>
        (selected.value &&
        (['queued', 'processing'].includes(selected.value.status) ||
            ['queued', 'processing'].includes(selected.value.ai_status ?? ''))
            ? selected.value
            : sources.value.find(
                  (source) =>
                      ['queued', 'processing'].includes(source.status) ||
                      ['queued', 'processing'].includes(source.ai_status ?? ''),
              )) ?? null,
);
function progressLabel(source: Source): string {
    switch (source.progress_stage) {
        case 'extracting':
            return t('source.progress.extracting');
        case 'processing_content':
            return t('source.progress.processing_content');
        case 'content_ready':
            return t('source.progress.content_ready');
        case 'analysis_queued':
            return t('source.progress.analysis_queued');
        case 'analyzing':
            return t('source.progress.analyzing');
        case 'publishing':
            return t('source.progress.publishing');
        case 'completed':
            return t('source.progress.completed');
        case 'failed':
            return t('source.progress.failed');
        case 'cancelled':
            return t('source.progress.cancelled');
        default:
            return t('source.progress.queued');
    }
}
const interactionLocked = computed(
    () =>
        project.status === 'archived' ||
        uploading.value ||
        savingDraft.value ||
        activeAction.value !== '' ||
        processActive.value,
);
const incompatibleCapabilities = computed(
    () =>
        draftGenerationConfiguration.value?.capabilities.filter(
            (capability) =>
                capability.state === 'enabled' &&
                ![
                    'web_application',
                    'flutter_mobile',
                    'monetary_operations',
                    'accounting_ledger',
                ].includes(capability.name),
        ) ?? [],
);

function draftFormSnapshot(): string {
    return JSON.stringify({
        overview: draftOverview.value,
        objectives: draftObjectives.value,
        preset: draftPreset.value,
        generation_configuration: draftGenerationConfiguration.value,
        brand_name: draftBrandName.value,
        navigation_labels: {
            en: draftNavigationLabelEn.value,
            km: draftNavigationLabelKm.value,
        },
        layout: draft.value?.stack.ui_configuration?.layout,
        mandatory_constraints: draftConstraints.value,
    });
}

const draftDirty = computed(
    () =>
        draft.value !== null &&
        draftBaseline.value !== '' &&
        draftFormSnapshot() !== draftBaseline.value,
);
useUnsavedChanges(draftDirty, () => t('common.unsavedChangesWarning'));

function capabilityLabel(name: string): string {
    switch (name) {
        case 'web_application':
            return t('source.capability.webApplication');
        case 'flutter_mobile':
            return t('source.capability.flutterMobile');
        case 'monetary_operations':
            return t('source.capability.monetaryOperations');
        case 'accounting_ledger':
            return t('source.capability.accountingLedger');
        case 'savings_lending':
            return t('source.capability.savingsLending');
        case 'lig_tenancy':
            return t('source.capability.ligTenancy');
        case 'offline_sync':
            return t('source.capability.offlineSync');
        case 'maps_gis':
            return t('source.capability.mapsGis');
        case 'advanced_search':
            return t('source.capability.advancedSearch');
        case 'reports_exports':
            return t('source.capability.reportsExports');
        case 'file_media':
            return t('source.capability.fileMedia');
        default:
            return name.replaceAll('_', ' ');
    }
}

function layoutLabel(layout: LayoutId): string {
    switch (layout) {
        case 'business-sidebar':
            return t('source.surface.businessSidebar');
        case 'compact-sidebar':
            return t('source.surface.compactSidebar');
        case 'sidebar-workspace':
            return t('source.surface.sidebarWorkspace');
        case 'adaptive-bottom-navigation':
            return t('source.surface.adaptiveBottom');
        case 'adaptive-drawer-navigation':
            return t('source.surface.adaptiveDrawer');
        default:
            return t('source.topNavigation');
    }
}

function recommendationSignalLabel(signal: string): string {
    switch (signal) {
        case 'browser_workflow':
            return t('source.recommendation.signal.browser_workflow');
        case 'multiple_roles':
            return t('source.recommendation.signal.multiple_roles');
        case 'administrative_work':
            return t('source.recommendation.signal.administrative_work');
        case 'many_workflows':
            return t('source.recommendation.signal.many_workflows');
        default:
            return signal.replaceAll('_', ' ');
    }
}

function recommendationLimitationLabel(limitation: string): string {
    switch (limitation) {
        case 'admin_layout_unavailable':
            return t(
                'source.recommendation.limitation.admin_layout_unavailable',
            );
        case 'mobile_layout_unavailable':
            return t(
                'source.recommendation.limitation.mobile_layout_unavailable',
            );
        default:
            return limitation.replaceAll('_', ' ');
    }
}

function selectLayout(layout: LayoutId): void {
    const ui = draft.value?.stack.ui_configuration;
    if (!ui) return;
    ui.layout = layout;
    const administration =
        layout === 'compact-sidebar' || layout === 'business-sidebar';
    const mobile =
        layout === 'adaptive-bottom-navigation' ||
        layout === 'adaptive-drawer-navigation';
    ui.navigation.surface = mobile
        ? 'flutter_mobile'
        : administration
          ? 'web_administration'
          : 'web_portal';
    if (mobile) {
        ui.surfaces.flutter_mobile = {
            enabled: true,
            target: 'mobile',
            preset: { id: layout, version: '1.0.0' },
        };
    } else if (administration) {
        ui.surfaces.web_administration = {
            enabled: true,
            target: 'web',
            preset: { id: layout, version: '1.0.0' },
        };
    } else {
        ui.surfaces.web_portal = {
            enabled: true,
            target: 'web',
            preset: { id: layout, version: '1.0.0' },
        };
    }
    syncPlatformCapabilities();
}

function toggleSurface(surface: SurfaceId, enabled: boolean): void {
    const ui = draft.value?.stack.ui_configuration;
    if (!ui) return;
    if (enabled) {
        const fallback: Record<SurfaceId, LayoutId> = {
            web_administration: 'business-sidebar',
            web_portal: 'top-navigation',
            flutter_mobile: 'adaptive-bottom-navigation',
        };
        selectLayout(
            (ui.surfaces[surface].preset?.id as LayoutId | undefined) ??
                fallback[surface],
        );
        return;
    }
    const enabledSurfaces = Object.entries(ui.surfaces).filter(
        ([, selection]) => selection.enabled,
    );
    if (enabledSurfaces.length <= 1 && ui.surfaces[surface].enabled) return;
    if (surface === 'flutter_mobile') {
        ui.surfaces.flutter_mobile = {
            enabled: false,
            target: 'mobile',
            preset: null,
        };
    } else if (surface === 'web_administration') {
        ui.surfaces.web_administration = {
            enabled: false,
            target: 'web',
            preset: null,
        };
    } else {
        ui.surfaces.web_portal = {
            enabled: false,
            target: 'web',
            preset: null,
        };
    }
    if (surfaceForLayout(ui.layout) === surface && enabledSurfaces.length > 1) {
        const next = Object.entries(ui.surfaces).find(
            ([, selection]) => selection.enabled && selection.preset,
        )?.[1].preset?.id as LayoutId | undefined;
        if (next) {
            ui.layout = next;
            ui.navigation.surface = surfaceForLayout(next);
        }
    }
    syncPlatformCapabilities();
}

function surfaceForLayout(layout: LayoutId): SurfaceId {
    if (layout === 'business-sidebar' || layout === 'compact-sidebar') {
        return 'web_administration';
    }
    if (
        layout === 'adaptive-bottom-navigation' ||
        layout === 'adaptive-drawer-navigation'
    ) {
        return 'flutter_mobile';
    }
    return 'web_portal';
}

function syncPlatformCapabilities(): void {
    const ui = draft.value?.stack.ui_configuration;
    const configuration = draftGenerationConfiguration.value;
    if (!ui || !configuration) return;
    const web =
        ui.surfaces.web_administration.enabled ||
        ui.surfaces.web_portal.enabled;
    const mobile = ui.surfaces.flutter_mobile.enabled;
    configuration.architecture.platforms = [
        ...(web ? ['responsive_web'] : []),
        ...(mobile ? ['flutter_mobile'] : []),
    ];
    for (const capability of configuration.capabilities) {
        if (capability.name === 'web_application') {
            capability.state = web ? 'enabled' : 'not_applicable';
            capability.reason = web
                ? 'The approved generation targets include a supported Web application.'
                : 'The approved generation targets do not require a Web application.';
        }
        if (capability.name === 'flutter_mobile') {
            capability.state = mobile ? 'enabled' : 'not_applicable';
            capability.reason = mobile
                ? 'The approved generation target requires the supported Flutter mobile application.'
                : 'The approved generation target does not require a Mobile application.';
        }
    }
}

function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}
async function json(url: string, init?: RequestInit) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', ...init?.headers },
        ...init,
    });
    const body = await response.json();
    if (!response.ok)
        throw new Error(
            body.error?.message ?? 'The request could not be completed.',
        );
    return body.data;
}
async function loadSources() {
    try {
        sources.value = await json(`/api/projects/${project.id}/sources`);
        if (selected.value)
            selected.value =
                sources.value.find((item) => item.id === selected.value?.id) ??
                null;
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : 'Unable to load sources.';
    } finally {
        loading.value = false;
    }
}
async function loadDraft() {
    try {
        const value = (await json(
            `/api/projects/${project.id}/spec-draft`,
        )) as SpecDraft | null;
        if (!value || draftDirty.value) return;
        draft.value = value;
        draftOverview.value = value.overview ?? '';
        draftObjectives.value = value.objectives.join('\n');
        draftPreset.value = value.stack.selected_preset;
        draftGenerationConfiguration.value =
            value.stack.generation_configuration;
        draftBrandName.value =
            value.stack.ui_configuration?.branding?.name?.trim() ||
            value.stack.ui_configuration?.brand_name?.trim() ||
            project.name;
        draftNavigationLabelEn.value =
            value.stack.ui_configuration?.navigation?.home_destination.labels.en?.trim() ||
            'Assets';
        draftNavigationLabelKm.value =
            value.stack.ui_configuration?.navigation?.home_destination.labels.km?.trim() ||
            'ទ្រព្យសម្បត្តិ';
        draftConstraints.value = value.stack.mandatory_constraints.join('\n');
        draftBaseline.value = draftFormSnapshot();
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : 'Unable to load AI draft.';
    }
}
async function saveDraft() {
    if (!draft.value) return;
    savingDraft.value = true;
    try {
        draft.value = await json(`/api/projects/${project.id}/spec-draft`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({
                ...draft.value,
                overview: draftOverview.value,
                objectives: draftObjectives.value
                    .split('\n')
                    .map((item) => item.trim())
                    .filter(Boolean),
                stack: {
                    ...draft.value.stack,
                    selected_preset: draftPreset.value,
                    preset_version: draft.value.stack.preset_version,
                    generation_configuration:
                        draftGenerationConfiguration.value ??
                        draft.value.stack.generation_configuration,
                    ui_configuration: {
                        ...draft.value.stack.ui_configuration,
                        configuration_version: '1.0.0',
                        layout:
                            draft.value.stack.ui_configuration?.layout ??
                            'top-navigation',
                        primary_color: '#087f5b',
                        brand_name: draftBrandName.value.trim(),
                        logo: null,
                        branding: {
                            name: draftBrandName.value.trim(),
                            logo: null,
                        },
                        navigation: {
                            ...(draft.value.stack.ui_configuration
                                ?.navigation ?? supportedNavigation),
                            home_destination: {
                                ...(draft.value.stack.ui_configuration
                                    ?.navigation?.home_destination ??
                                    supportedNavigation.home_destination),
                                labels: {
                                    en: draftNavigationLabelEn.value.trim(),
                                    km: draftNavigationLabelKm.value.trim(),
                                },
                            },
                        },
                        appearance: 'light',
                        density: 'comfortable',
                        languages: ['en', 'km'],
                        surfaces: draft.value.stack.ui_configuration
                            ?.surfaces ?? {
                            web_administration: {
                                enabled: false,
                                target: 'web',
                                preset: null,
                            },
                            web_portal: {
                                enabled: true,
                                target: 'web',
                                preset: {
                                    id: 'top-navigation',
                                    version: '1.0.0',
                                },
                            },
                            flutter_mobile: {
                                enabled: false,
                                target: 'mobile',
                                preset: null,
                            },
                        },
                    },
                    mandatory_constraints: draftConstraints.value
                        .split('\n')
                        .map((item) => item.trim())
                        .filter(Boolean),
                },
            }),
        });
        draftBaseline.value = draftFormSnapshot();
        error.value = '';
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : 'Unable to save AI draft.';
    } finally {
        savingDraft.value = false;
    }
}
async function openSource(source: Source) {
    activeAction.value = `open:${source.id}`;
    selected.value = source;
    segments.value = [];
    if (!['ready', 'correction_required'].includes(source.status)) {
        activeAction.value = '';
        return;
    }
    try {
        segments.value = await json(
            `/api/projects/${project.id}/source-versions/${source.source_version_id}/segments`,
        );
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to load extracted text.';
    } finally {
        activeAction.value = '';
    }
}
function upload() {
    if (!file.value) return;
    uploading.value = true;
    error.value = '';
    uploadProgress.value = 0;
    const form = new FormData();
    form.append('document', file.value);
    const request = new XMLHttpRequest();
    request.open('POST', `/api/projects/${project.id}/sources`);
    request.setRequestHeader('Accept', 'application/json');
    request.setRequestHeader('X-CSRF-TOKEN', csrf());
    request.upload.onprogress = (event) => {
        if (event.lengthComputable)
            uploadProgress.value = Math.round(
                (event.loaded / event.total) * 100,
            );
    };
    request.onload = async () => {
        uploading.value = false;
        if (request.status < 200 || request.status >= 300) {
            try {
                error.value =
                    JSON.parse(request.responseText).error?.message ??
                    'Upload failed.';
            } catch {
                error.value = 'Upload failed.';
            }
            return;
        }
        file.value = null;
        await refreshNow();
    };
    request.onerror = () => {
        uploading.value = false;
        error.value = 'The upload connection failed.';
    };
    request.send(form);
}
async function saveCorrection(segment: Segment) {
    activeAction.value = `correction:${segment.id}`;
    try {
        await json(
            `/api/projects/${project.id}/source-segments/${segment.id}/correction`,
            {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    corrected_text: segment.corrected_text,
                }),
            },
        );
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to save correction.';
    } finally {
        activeAction.value = '';
    }
}
async function act(source: Source, action: 'retry' | 'cancel') {
    activeAction.value = `${action}:${source.id}`;
    try {
        await json(
            `/api/projects/${project.id}/source-versions/${source.source_version_id}/${action}`,
            { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf() } },
        );
        await refreshNow();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : `Unable to ${action} extraction.`;
    } finally {
        activeAction.value = '';
    }
}
async function extractRequirements(source: Source) {
    activeAction.value = `extract:${source.id}`;
    try {
        await json(
            `/api/projects/${project.id}/source-versions/${source.source_version_id}/ai-extractions`,
            { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf() } },
        );
        error.value = '';
        await refreshNow();
    } catch (cause) {
        error.value =
            cause instanceof Error
                ? cause.message
                : 'Unable to start requirement extraction.';
    } finally {
        activeAction.value = '';
    }
}
const { lastUpdatedAt, refreshNow } = useLivePolling(
    async () => {
        await Promise.all([loadSources(), loadDraft()]);
    },
    { active: () => processActive.value },
);
</script>

<template>
    <div
        class="grid gap-5"
        :class="
            props.mode === 'source'
                ? 'xl:grid-cols-[360px_minmax(0,1fr)]'
                : 'grid-cols-1'
        "
    >
        <aside
            v-if="props.mode === 'source'"
            class="h-fit rounded-xl border bg-card p-5 shadow-sm"
        >
            <h2 class="text-xl font-semibold">{{ t('source.title') }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ t('source.help') }}
            </p>
            <form class="mt-5 space-y-3" @submit.prevent="upload">
                <input
                    type="file"
                    :disabled="interactionLocked"
                    accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    class="block w-full text-sm"
                    @change="
                        file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <button
                    :disabled="!file || interactionLocked"
                    class="flex items-center gap-2 rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-40"
                >
                    <LoaderCircle
                        v-if="uploading"
                        class="size-4 animate-spin"
                    />
                    <FileUp v-else class="size-4" />{{
                        uploading
                            ? `${t('source.uploading')} ${uploadProgress}%`
                            : t('source.upload')
                    }}
                </button>
                <div
                    v-if="uploading"
                    class="h-1.5 overflow-hidden rounded bg-muted"
                >
                    <div
                        class="h-full bg-emerald-600"
                        :style="{ width: `${uploadProgress}%` }"
                    />
                </div>
            </form>
            <LiveProcessStatus
                class="mt-4"
                :active="processActive"
                :label="
                    activeSource
                        ? `${progressLabel(activeSource)} · ${activeSource.progress_percent}%`
                        : t('process.inProgress')
                "
                :progress="activeSource?.progress_percent"
                :last-updated-at="lastUpdatedAt"
            />
            <p
                v-if="error"
                class="mt-4 rounded-md bg-red-500/10 p-3 text-sm text-red-700"
            >
                {{ error }}
            </p>
            <p v-if="loading" class="mt-5 text-sm text-muted-foreground">
                {{ t('common.loading') }}
            </p>
            <div v-else class="mt-5 space-y-2">
                <button
                    v-for="source in sources"
                    :key="source.id"
                    class="w-full rounded-lg border p-3 text-left hover:bg-muted"
                    :class="{
                        'border-emerald-600': selected?.id === source.id,
                    }"
                    :disabled="activeAction !== ''"
                    @click="openSource(source)"
                >
                    <span
                        class="flex items-center gap-2 truncate text-sm font-medium"
                    >
                        <LoaderCircle
                            v-if="activeAction === `open:${source.id}`"
                            class="size-3.5 shrink-0 animate-spin"
                        />{{ source.original_name }}</span
                    >
                    <span class="mt-1 block text-xs text-muted-foreground"
                        >v{{ source.version }} · {{ source.status }} ·
                        {{ Math.ceil(source.byte_size / 1024) }} KB</span
                    >
                    <span
                        v-if="source.ai_status"
                        class="mt-1 block text-xs text-emerald-700"
                        >{{ t('source.aiAnalysis') }}:
                        {{ source.ai_status.replaceAll('_', ' ') }}</span
                    >
                    <div
                        v-if="
                            ['queued', 'processing'].includes(source.status) ||
                            ['queued', 'processing'].includes(
                                source.ai_status ?? '',
                            )
                        "
                        class="mt-2"
                    >
                        <div
                            class="flex justify-between gap-2 text-xs text-muted-foreground"
                        >
                            <span>{{ progressLabel(source) }}</span>
                            <span>{{ source.progress_percent }}%</span>
                        </div>
                        <div
                            class="mt-1 h-1.5 overflow-hidden rounded bg-muted"
                        >
                            <div
                                class="h-full bg-emerald-600 transition-all duration-500"
                                :style="{
                                    width: `${source.progress_percent}%`,
                                }"
                            />
                        </div>
                    </div>
                </button>
                <p
                    v-if="!sources.length"
                    class="rounded-lg border border-dashed p-5 text-center text-sm text-muted-foreground"
                >
                    {{ t('source.empty') }}
                </p>
            </div>
        </aside>
        <section class="rounded-xl border bg-card p-5 shadow-sm">
            <div v-if="draft" class="mb-5 rounded-xl border bg-muted/30 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="font-semibold">
                            {{
                                props.mode === 'target'
                                    ? t('source.generationTarget')
                                    : t('source.overview')
                            }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{
                                props.mode === 'target'
                                    ? t('source.generationTargetHelp')
                                    : t('source.aiPrefill')
                            }}
                            ·
                            {{ draft.review_status.replaceAll('_', ' ') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            aria-live="polite"
                            class="rounded-full border px-2.5 py-1 text-xs font-medium"
                            :class="
                                draftDirty
                                    ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200'
                                    : 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200'
                            "
                        >
                            {{
                                savingDraft
                                    ? t('common.saving')
                                    : draftDirty
                                      ? t('common.unsavedChanges')
                                      : t('common.saved')
                            }}
                        </span>
                        <button
                            :disabled="interactionLocked || !draftDirty"
                            class="flex items-center gap-2 rounded-md border bg-background px-3 py-2 text-sm disabled:opacity-50"
                            @click="saveDraft"
                        >
                            <LoaderCircle
                                v-if="savingDraft"
                                class="size-4 animate-spin"
                            />
                            <Save v-else class="size-4" />{{
                                savingDraft
                                    ? t('common.saving')
                                    : t('common.save')
                            }}
                        </button>
                    </div>
                </div>
                <label
                    v-if="props.mode === 'source'"
                    class="mt-4 block text-sm font-medium"
                >
                    {{ t('source.summary') }}
                    <textarea
                        v-model="draftOverview"
                        rows="6"
                        class="mt-1.5 w-full rounded-md border bg-background p-3 text-sm"
                    />
                </label>
                <label
                    v-if="props.mode === 'source'"
                    class="mt-3 block text-sm font-medium"
                >
                    {{ t('source.objectives') }}
                    <textarea
                        v-model="draftObjectives"
                        rows="5"
                        class="mt-1.5 w-full rounded-md border bg-background p-3 text-sm"
                        :placeholder="t('source.onePerLine')"
                    />
                </label>
                <div
                    v-if="props.mode === 'target'"
                    class="mt-4 rounded-lg border bg-background p-4"
                >
                    <h3 class="font-medium">
                        {{ t('source.generationTarget') }}
                    </h3>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ t('source.generationTargetHelp') }}
                    </p>
                    <label class="mt-3 block text-sm font-medium">
                        {{ t('source.supportedPreset') }}
                        <select
                            v-model="draftPreset"
                            class="mt-1.5 w-full rounded-md border bg-background p-2"
                        >
                            <option value="business-web-laravel-vue-pg">
                                {{ t('source.businessWebPreset') }}
                            </option>
                        </select>
                    </label>
                    <p class="mt-2 text-xs text-emerald-700">
                        {{ t('source.supportedPresetDetails') }}
                    </p>
                    <details
                        v-if="draftGenerationConfiguration"
                        class="mt-4 rounded-lg border bg-muted/20 p-3"
                        open
                    >
                        <summary class="cursor-pointer font-medium">
                            {{ t('source.standardConfiguration') }}
                        </summary>
                        <p class="mt-2 text-xs text-muted-foreground">
                            {{ t('source.standardConfigurationHelp') }}
                        </p>
                        <div class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                            <div class="rounded-md border bg-background p-3">
                                <span class="text-xs text-muted-foreground">{{
                                    t('source.standardProfile')
                                }}</span>
                                <p class="font-medium">
                                    {{
                                        draftGenerationConfiguration
                                            .standard_profile.id
                                    }}@{{
                                        draftGenerationConfiguration
                                            .standard_profile.version
                                    }}
                                </p>
                            </div>
                            <label class="rounded-md border bg-background p-3">
                                <span class="text-xs text-muted-foreground">{{
                                    t('source.businessTimezone')
                                }}</span>
                                <select
                                    v-model="
                                        draftGenerationConfiguration.business_timezone
                                    "
                                    class="mt-1 w-full rounded-md border bg-background p-2"
                                >
                                    <option value="Asia/Phnom_Penh">
                                        Asia/Phnom_Penh
                                    </option>
                                    <option value="UTC">UTC</option>
                                </select>
                            </label>
                            <div class="rounded-md border bg-background p-3">
                                <span class="text-xs text-muted-foreground">{{
                                    t('source.permissionDataScope')
                                }}</span>
                                <p class="font-medium">
                                    {{
                                        draftGenerationConfiguration
                                            .authorization.permission_model
                                    }}
                                    ·
                                    {{
                                        draftGenerationConfiguration
                                            .authorization.data_scope
                                    }}
                                </p>
                            </div>
                            <div class="rounded-md border bg-background p-3">
                                <span class="text-xs text-muted-foreground">{{
                                    t('source.lockedToolchain')
                                }}</span>
                                <p class="mt-1 text-xs">
                                    PHP
                                    {{
                                        draftGenerationConfiguration.toolchain
                                            .php
                                    }}
                                    · Laravel
                                    {{
                                        draftGenerationConfiguration.toolchain
                                            .laravel
                                    }}
                                    · Node
                                    {{
                                        draftGenerationConfiguration.toolchain
                                            .node
                                    }}
                                    · PostgreSQL
                                    {{
                                        draftGenerationConfiguration.toolchain
                                            .postgresql
                                    }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-4 space-y-3">
                            <h4 class="text-sm font-medium">
                                {{ t('source.capabilityDecisions') }}
                            </h4>
                            <article
                                v-for="capability in draftGenerationConfiguration.capabilities"
                                :key="capability.name"
                                class="rounded-md border bg-background p-3"
                            >
                                <p class="text-sm font-medium">
                                    {{ capabilityLabel(capability.name) }}
                                </p>
                                <div
                                    class="mt-2 grid items-start gap-2 md:grid-cols-[minmax(0,1fr)_minmax(220px,280px)]"
                                >
                                    <input
                                        v-model="capability.reason"
                                        maxlength="2000"
                                        class="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        :aria-label="`${capabilityLabel(capability.name)} ${t('source.capabilityReason')}`"
                                    />
                                    <select
                                        v-model="capability.state"
                                        class="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        :aria-label="
                                            capabilityLabel(capability.name)
                                        "
                                    >
                                        <option value="enabled">
                                            {{
                                                t(
                                                    'source.capabilityState.enabled',
                                                )
                                            }}
                                        </option>
                                        <option value="not_applicable">
                                            {{
                                                t(
                                                    'source.capabilityState.notApplicable',
                                                )
                                            }}
                                        </option>
                                        <option value="unsupported">
                                            {{
                                                t(
                                                    'source.capabilityState.unsupported',
                                                )
                                            }}
                                        </option>
                                        <option value="blocked">
                                            {{
                                                t(
                                                    'source.capabilityState.blocked',
                                                )
                                            }}
                                        </option>
                                    </select>
                                </div>
                                <p
                                    v-if="
                                        capability.requirement_references.length
                                    "
                                    class="mt-2 text-xs text-muted-foreground"
                                >
                                    {{ t('source.requirementReferences') }}:
                                    {{
                                        capability.requirement_references.join(
                                            ', ',
                                        )
                                    }}
                                </p>
                            </article>
                        </div>
                        <p
                            v-if="incompatibleCapabilities.length"
                            role="alert"
                            class="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950"
                        >
                            {{ t('source.incompatibleCapabilities') }}:
                            {{
                                incompatibleCapabilities
                                    .map((item) => capabilityLabel(item.name))
                                    .join(', ')
                            }}
                        </p>
                    </details>
                    <fieldset
                        v-if="draft.stack.ui_configuration"
                        class="mt-4 rounded-lg border bg-muted/20 p-4"
                    >
                        <legend class="px-1 font-medium">
                            {{ t('source.layoutBranding') }}
                        </legend>
                        <p class="text-xs text-muted-foreground">
                            {{ t('source.surfaceSelectorHelp') }}
                        </p>
                        <section
                            v-if="draft.stack.ui_configuration.recommendation"
                            class="mt-3 rounded-md border border-sky-300 bg-sky-50 p-3 text-sky-950"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h4 class="text-sm font-medium">
                                    {{ t('source.recommendation.title') }}
                                </h4>
                                <span
                                    class="rounded-full bg-sky-100 px-2 py-0.5 text-xs"
                                >
                                    {{ t('source.recommendation.fromTor') }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm font-medium">
                                {{
                                    layoutLabel(
                                        draft.stack.ui_configuration
                                            .recommendation.preset.id,
                                    )
                                }}
                                · v{{
                                    draft.stack.ui_configuration.recommendation
                                        .preset.version
                                }}
                            </p>
                            <p class="mt-1 text-sm">
                                {{ t('source.recommendation.reason') }}
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                                <li
                                    v-for="signal in draft.stack
                                        .ui_configuration.recommendation
                                        .tor_signals"
                                    :key="signal"
                                >
                                    {{ recommendationSignalLabel(signal) }}
                                </li>
                            </ul>
                            <div
                                v-if="
                                    draft.stack.ui_configuration.recommendation
                                        .limitations.length
                                "
                                class="mt-2 border-t border-sky-200 pt-2 text-xs"
                            >
                                <p class="font-medium">
                                    {{ t('source.recommendation.limitations') }}
                                </p>
                                <p
                                    v-for="limitation in draft.stack
                                        .ui_configuration.recommendation
                                        .limitations"
                                    :key="limitation"
                                    class="mt-1"
                                >
                                    {{
                                        recommendationLimitationLabel(
                                            limitation,
                                        )
                                    }}
                                </p>
                            </div>
                        </section>
                        <div class="mt-3 grid gap-3">
                            <section
                                class="rounded-md border bg-background p-3"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <h4 class="text-sm font-medium">
                                        {{
                                            t(
                                                'source.surface.webAdministration',
                                            )
                                        }}
                                    </h4>
                                    <label
                                        class="flex cursor-pointer items-center gap-2 text-xs"
                                    >
                                        <input
                                            :checked="
                                                draft.stack.ui_configuration
                                                    .surfaces.web_administration
                                                    .enabled
                                            "
                                            type="checkbox"
                                            @change="
                                                toggleSurface(
                                                    'web_administration',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).checked,
                                                )
                                            "
                                        />
                                        {{ t('source.surface.included') }}
                                    </label>
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ t('source.surface.adminHelp') }}
                                </p>
                                <label
                                    class="mt-3 flex cursor-pointer gap-2 text-sm"
                                >
                                    <input
                                        :checked="
                                            draft.stack.ui_configuration
                                                .surfaces.web_administration
                                                .preset?.id ===
                                            'business-sidebar'
                                        "
                                        type="radio"
                                        name="web-administration-layout-preset"
                                        value="business-sidebar"
                                        @change="
                                            selectLayout('business-sidebar')
                                        "
                                    />
                                    {{ t('source.surface.businessSidebar') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v1.0.0</span
                                    >
                                </label>
                                <label
                                    class="mt-2 flex cursor-pointer gap-2 text-sm"
                                >
                                    <input
                                        :checked="
                                            draft.stack.ui_configuration
                                                .surfaces.web_administration
                                                .preset?.id ===
                                            'compact-sidebar'
                                        "
                                        type="radio"
                                        name="web-administration-layout-preset"
                                        value="compact-sidebar"
                                        @change="
                                            selectLayout('compact-sidebar')
                                        "
                                    />
                                    {{ t('source.surface.compactSidebar') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v1.0.0</span
                                    >
                                </label>
                                <p class="mt-3 text-xs text-emerald-700">
                                    {{ t('source.surface.verified') }}
                                </p>
                            </section>
                            <section
                                class="rounded-md border border-emerald-300 bg-background p-3"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <h4 class="text-sm font-medium">
                                        {{ t('source.surface.webPortal') }}
                                    </h4>
                                    <label
                                        class="flex cursor-pointer items-center gap-2 text-xs"
                                    >
                                        <input
                                            :checked="
                                                draft.stack.ui_configuration
                                                    .surfaces.web_portal.enabled
                                            "
                                            type="checkbox"
                                            @change="
                                                toggleSurface(
                                                    'web_portal',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).checked,
                                                )
                                            "
                                        />
                                        {{ t('source.surface.included') }}
                                    </label>
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ t('source.surface.portalHelp') }}
                                </p>
                                <label
                                    class="mt-3 flex cursor-pointer gap-2 text-sm"
                                >
                                    <input
                                        :checked="
                                            draft.stack.ui_configuration
                                                .surfaces.web_portal.preset
                                                ?.id === 'top-navigation'
                                        "
                                        type="radio"
                                        name="web-portal-layout-preset"
                                        value="top-navigation"
                                        @change="selectLayout('top-navigation')"
                                    />
                                    {{ t('source.topNavigation') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v1.0.0</span
                                    >
                                </label>
                                <label
                                    class="mt-2 flex cursor-pointer gap-2 text-sm"
                                >
                                    <input
                                        :checked="
                                            draft.stack.ui_configuration
                                                .surfaces.web_portal.preset
                                                ?.id === 'sidebar-workspace'
                                        "
                                        type="radio"
                                        name="web-portal-layout-preset"
                                        value="sidebar-workspace"
                                        @change="
                                            selectLayout('sidebar-workspace')
                                        "
                                    />
                                    {{ t('source.surface.sidebarWorkspace') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v1.0.0</span
                                    >
                                </label>
                                <p class="mt-3 text-xs text-emerald-700">
                                    {{ t('source.surface.verified') }}
                                </p>
                                <details class="mt-3 border-t pt-3">
                                    <summary
                                        class="cursor-pointer text-sm font-medium"
                                    >
                                        {{ t('source.preview.open') }}
                                    </summary>
                                    <p
                                        class="mt-2 text-xs text-muted-foreground"
                                    >
                                        {{ t('source.preview.help') }}
                                    </p>
                                    <div class="mt-3 grid gap-3 lg:grid-cols-3">
                                        <label class="text-xs font-medium"
                                            >{{ t('source.preview.page')
                                            }}<select
                                                v-model="previewPage"
                                                class="mt-1 w-full rounded-md border bg-background p-2"
                                            >
                                                <option value="dashboard">
                                                    {{
                                                        t(
                                                            'source.preview.dashboard',
                                                        )
                                                    }}
                                                </option>
                                                <option value="list">
                                                    {{
                                                        t('source.preview.list')
                                                    }}
                                                </option>
                                                <option value="form">
                                                    {{
                                                        t('source.preview.form')
                                                    }}
                                                </option>
                                                <option value="detail">
                                                    {{
                                                        t(
                                                            'source.preview.detail',
                                                        )
                                                    }}
                                                </option>
                                            </select></label
                                        >
                                        <label class="text-xs font-medium"
                                            >{{ t('source.preview.language')
                                            }}<select
                                                v-model="previewLanguage"
                                                class="mt-1 w-full rounded-md border bg-background p-2"
                                            >
                                                <option value="en">
                                                    English
                                                </option>
                                                <option value="km">
                                                    ខ្មែរ
                                                </option>
                                            </select></label
                                        >
                                        <label class="text-xs font-medium"
                                            >{{ t('source.preview.viewport')
                                            }}<select
                                                v-model="previewViewport"
                                                class="mt-1 w-full rounded-md border bg-background p-2"
                                            >
                                                <option value="desktop">
                                                    {{
                                                        t(
                                                            'source.preview.desktop',
                                                        )
                                                    }}
                                                </option>
                                                <option value="tablet">
                                                    {{
                                                        t(
                                                            'source.preview.tablet',
                                                        )
                                                    }}
                                                </option>
                                                <option value="phone">
                                                    {{
                                                        t(
                                                            'source.preview.phone',
                                                        )
                                                    }}
                                                </option>
                                            </select></label
                                        >
                                    </div>
                                    <div
                                        class="mt-3 overflow-x-auto rounded-lg bg-muted/40 p-3"
                                    >
                                        <TopNavigationPresetPreview
                                            :brand-name="
                                                draftBrandName || project.name
                                            "
                                            :home-label="
                                                previewLanguage === 'km'
                                                    ? draftNavigationLabelKm
                                                    : draftNavigationLabelEn
                                            "
                                            :language="previewLanguage"
                                            :layout="
                                                draft.stack.ui_configuration
                                                    .layout
                                            "
                                            :page="previewPage"
                                            :viewport="previewViewport"
                                        />
                                    </div>
                                </details>
                            </section>
                            <section
                                class="rounded-md border bg-background p-3"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <h4 class="text-sm font-medium">
                                        {{ t('source.surface.flutterMobile') }}
                                    </h4>
                                    <label
                                        class="flex cursor-pointer items-center gap-2 text-xs"
                                    >
                                        <input
                                            :checked="
                                                draft.stack.ui_configuration
                                                    .surfaces.flutter_mobile
                                                    .enabled
                                            "
                                            type="checkbox"
                                            @change="
                                                toggleSurface(
                                                    'flutter_mobile',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).checked,
                                                )
                                            "
                                        />
                                        {{ t('source.surface.included') }}
                                    </label>
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ t('source.surface.mobileHelp') }}
                                </p>
                                <label
                                    class="mt-3 flex cursor-pointer gap-2 text-sm"
                                >
                                    <input
                                        :checked="
                                            draft.stack.ui_configuration
                                                .surfaces.flutter_mobile.preset
                                                ?.id ===
                                            'adaptive-bottom-navigation'
                                        "
                                        type="radio"
                                        name="flutter-mobile-layout-preset"
                                        value="adaptive-bottom-navigation"
                                        @change="
                                            selectLayout(
                                                'adaptive-bottom-navigation',
                                            )
                                        "
                                    />
                                    {{ t('source.surface.adaptiveBottom') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v1.0.0</span
                                    >
                                </label>
                                <label
                                    class="mt-2 flex cursor-pointer gap-2 text-sm"
                                >
                                    <input
                                        :checked="
                                            draft.stack.ui_configuration
                                                .surfaces.flutter_mobile.preset
                                                ?.id ===
                                            'adaptive-drawer-navigation'
                                        "
                                        type="radio"
                                        name="flutter-mobile-layout-preset"
                                        value="adaptive-drawer-navigation"
                                        @change="
                                            selectLayout(
                                                'adaptive-drawer-navigation',
                                            )
                                        "
                                    />
                                    {{ t('source.surface.adaptiveDrawer') }}
                                    <span class="text-xs text-muted-foreground"
                                        >v1.0.0</span
                                    >
                                </label>
                                <p class="mt-3 text-xs text-emerald-700">
                                    {{ t('source.surface.verified') }}
                                </p>
                            </section>
                        </div>
                        <div
                            class="mt-3 rounded-md border bg-background p-3 text-sm"
                        >
                            <h4 class="font-medium">
                                {{ t('source.surface.reviewSummary') }}
                            </h4>
                            <p class="mt-1 text-muted-foreground">
                                {{ t('source.surface.selected') }}:
                                {{
                                    layoutLabel(
                                        draft.stack.ui_configuration.layout,
                                    )
                                }}
                                · v1.0.0
                            </p>
                        </div>
                        <section
                            class="mt-3 rounded-md border bg-background p-3"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-2"
                            >
                                <div>
                                    <h4 class="text-sm font-medium">
                                        {{ t('source.navigation.title') }}
                                    </h4>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ t('source.navigation.help') }}
                                    </p>
                                </div>
                                <span
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800"
                                    >v1.0.0</span
                                >
                            </div>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <label class="text-xs font-medium">
                                    {{ t('source.navigation.labelEn') }}
                                    <input
                                        v-model="draftNavigationLabelEn"
                                        maxlength="80"
                                        required
                                        class="mt-1 w-full rounded-md border bg-background p-2 text-sm"
                                    />
                                    <span
                                        class="mt-1 block font-normal text-muted-foreground"
                                        >{{
                                            draftNavigationLabelEn.length
                                        }}/80</span
                                    >
                                </label>
                                <label class="text-xs font-medium">
                                    {{ t('source.navigation.labelKm') }}
                                    <input
                                        v-model="draftNavigationLabelKm"
                                        maxlength="80"
                                        required
                                        lang="km"
                                        class="mt-1 w-full rounded-md border bg-background p-2 text-sm"
                                    />
                                    <span
                                        class="mt-1 block font-normal text-muted-foreground"
                                        >{{
                                            draftNavigationLabelKm.length
                                        }}/80</span
                                    >
                                </label>
                            </div>
                            <dl class="mt-3 grid gap-3 text-xs sm:grid-cols-3">
                                <div>
                                    <dt class="font-medium">
                                        {{ t('source.navigation.home') }}
                                    </dt>
                                    <dd class="mt-1 text-muted-foreground">
                                        {{ draftNavigationLabelEn }} /
                                        {{ draftNavigationLabelKm }} · /assets
                                    </dd>
                                </div>
                                <div>
                                    <dt class="font-medium">
                                        {{ t('source.navigation.roles') }}
                                    </dt>
                                    <dd class="mt-1 text-muted-foreground">
                                        Admin · Staff
                                    </dd>
                                </div>
                                <div>
                                    <dt class="font-medium">
                                        {{ t('source.navigation.utilities') }}
                                    </dt>
                                    <dd class="mt-1 text-muted-foreground">
                                        {{
                                            t('source.navigation.utilityValue')
                                        }}
                                    </dd>
                                </div>
                            </dl>
                            <p class="mt-3 text-xs text-amber-700">
                                {{ t('source.navigation.locked') }}
                            </p>
                        </section>
                    </fieldset>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <label class="block text-sm font-medium">
                            {{ t('source.brandName') }}
                            <input
                                v-model="draftBrandName"
                                maxlength="120"
                                class="mt-1.5 w-full rounded-md border bg-background p-2"
                            />
                            <span
                                class="mt-1 block text-xs font-normal text-muted-foreground"
                            >
                                {{ t('source.brandNameHelp') }} ·
                                {{ draftBrandName.length }}/120
                            </span>
                        </label>
                        <label class="block text-sm font-medium">
                            {{ t('source.primaryPalette') }}
                            <select
                                class="mt-1.5 w-full rounded-md border bg-background p-2"
                                disabled
                            >
                                <option>{{ t('source.forestPalette') }}</option>
                            </select>
                        </label>
                        <label class="block text-sm font-medium">
                            {{ t('source.applicationLanguages') }}
                            <select
                                class="mt-1.5 w-full rounded-md border bg-background p-2"
                                disabled
                            >
                                <option>{{ t('source.englishKhmer') }}</option>
                            </select>
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ t('source.fixedAppearance') }}
                    </p>
                    <label class="mt-3 block text-sm font-medium">
                        {{ t('source.mandatoryConstraints') }}
                        <textarea
                            v-model="draftConstraints"
                            rows="4"
                            class="mt-1.5 w-full rounded-md border bg-background p-3 text-sm"
                            :placeholder="t('source.onePerLine')"
                        />
                    </label>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ t('source.unsupportedWarning') }}
                    </p>
                </div>
                <div
                    v-if="props.mode === 'source'"
                    class="mt-4 grid gap-3 md:grid-cols-3"
                >
                    <div class="rounded-md border bg-background p-3">
                        <h3 class="text-sm font-medium">
                            {{ t('source.actors') }}
                        </h3>
                        <p
                            v-for="actor in draft.actors"
                            :key="actor.name"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ actor.name }}
                        </p>
                    </div>
                    <div class="rounded-md border bg-background p-3">
                        <h3 class="text-sm font-medium">
                            {{ t('source.entities') }}
                        </h3>
                        <p
                            v-for="entity in draft.entities"
                            :key="entity.name"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ entity.name }} ({{ entity.table }})
                        </p>
                    </div>
                    <div class="rounded-md border bg-background p-3">
                        <h3 class="text-sm font-medium">
                            {{ t('source.workflows') }}
                        </h3>
                        <p
                            v-for="workflow in draft.workflows"
                            :key="workflow.name"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ workflow.name }}
                        </p>
                    </div>
                </div>
            </div>
            <div
                v-if="selected"
                class="flex flex-wrap items-center justify-between gap-3"
            >
                <div>
                    <h2 class="font-semibold">{{ selected.original_name }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ t('source.state') }}: {{ selected.status }}
                    </p>
                    <p
                        v-if="selected.failure_code"
                        class="mt-1 text-sm text-red-700"
                    >
                        {{ t('source.failedHelp') }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <a
                        :href="`/api/projects/${project.id}/source-versions/${selected.source_version_id}/download`"
                        class="rounded-md border p-2"
                        :title="t('source.download')"
                        ><Download class="size-4"
                    /></a>
                    <button
                        v-if="
                            (selected.status === 'ready' ||
                                selected.status === 'correction_required') &&
                            (!selected.ai_status ||
                                ['failed', 'cancelled'].includes(
                                    selected.ai_status,
                                ))
                        "
                        :disabled="interactionLocked"
                        class="flex items-center gap-2 rounded-md bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                        @click="extractRequirements(selected)"
                    >
                        <LoaderCircle
                            v-if="activeAction === `extract:${selected.id}`"
                            class="size-4 animate-spin"
                        />
                        {{ t('source.extract') }}
                    </button>
                    <button
                        v-if="
                            selected.status === 'failed' ||
                            selected.status === 'cancelled'
                        "
                        class="flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
                        :disabled="interactionLocked"
                        @click="act(selected, 'retry')"
                    >
                        <LoaderCircle
                            v-if="activeAction === `retry:${selected.id}`"
                            class="size-4 animate-spin"
                        />
                        <RefreshCw v-else class="size-4" />{{
                            t('common.retry')
                        }}
                    </button>
                    <button
                        v-if="
                            selected.status === 'queued' ||
                            selected.status === 'processing'
                        "
                        class="rounded-md border px-3 py-2 text-sm"
                        :disabled="activeAction !== ''"
                        @click="act(selected, 'cancel')"
                    >
                        <LoaderCircle
                            v-if="activeAction === `cancel:${selected.id}`"
                            class="mr-1 inline size-4 animate-spin"
                        />
                        {{ t('common.cancel') }}
                    </button>
                </div>
            </div>
            <p
                v-if="selected?.status === 'correction_required'"
                class="mt-4 rounded-md bg-amber-500/10 p-3 text-sm text-amber-800"
            >
                {{ t('source.correctionHelp') }}
            </p>
            <iframe
                v-if="selected?.media_type === 'application/pdf'"
                :src="`/api/projects/${project.id}/source-versions/${selected.source_version_id}/download`"
                sandbox=""
                :title="t('source.preview')"
                class="mt-5 h-80 w-full rounded-lg border bg-muted"
            />
            <div v-if="segments.length" class="mt-5 space-y-3">
                <article
                    v-for="segment in segments"
                    :key="segment.id"
                    class="rounded-lg border p-4"
                >
                    <div
                        class="flex justify-between gap-3 text-xs text-muted-foreground"
                    >
                        <span
                            >#{{ segment.position + 1 }} ·
                            {{ segment.kind }}</span
                        ><code
                            >{{ segment.anchor_type }}
                            {{ JSON.stringify(segment.anchor) }}</code
                        >
                    </div>
                    <p class="mt-3 text-sm whitespace-pre-wrap">
                        {{ segment.original_text }}
                    </p>
                    <div class="mt-3 flex gap-2">
                        <textarea
                            v-model="segment.corrected_text"
                            :placeholder="segment.original_text"
                            class="min-h-20 flex-1 rounded-md border bg-background p-2 text-sm"
                        /><button
                            :disabled="interactionLocked"
                            class="h-fit rounded-md border p-2"
                            :title="t('source.saveCorrection')"
                            @click="saveCorrection(segment)"
                        >
                            <LoaderCircle
                                v-if="
                                    activeAction === `correction:${segment.id}`
                                "
                                class="size-4 animate-spin"
                            />
                            <Save v-else class="size-4" />
                        </button>
                    </div>
                </article>
            </div>
            <p v-else class="mt-8 text-center text-sm text-muted-foreground">
                {{
                    selected
                        ? ['queued', 'processing'].includes(selected.status)
                            ? t('source.extracting')
                            : t('source.noSegments')
                        : t('source.select')
                }}
            </p>
        </section>
    </div>
</template>
