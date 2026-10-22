<script setup lang="ts">
import { Clock3, LoaderCircle, RefreshCw, UserRound } from '@lucide/vue';
import { computed, inject, onMounted, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

interface Project {
    id: string;
}
interface ActivityEvent {
    id: string;
    event: string;
    subject_type: string;
    subject_id: string;
    metadata: Record<string, unknown>;
    actor: { id: number; name: string } | null;
    created_at: string;
}

const project = inject<Project>('project')!;
const { locale, t } = useLocale();
const events = ref<ActivityEvent[]>([]);
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref('');
const hasEvents = computed(() => events.value.length > 0);

function label(event: string): string {
    const labels: Record<string, string> = {
        'project.created': t('activity.projectCreated'),
        'project.updated': t('activity.projectUpdated'),
        'project.archived': t('activity.projectArchived'),
        'project.restored': t('activity.projectRestored'),
        'source.uploaded': t('activity.sourceUploaded'),
        'source.segment_corrected': t('activity.sourceCorrected'),
        'source.downloaded': t('activity.sourceDownloaded'),
        'ai_extraction.requested': t('activity.aiRequested'),
        'assistant.response_generated': t('activity.assistantGenerated'),
        'clarification.answered': t('activity.clarificationAnswered'),
        'specification.draft_updated': t('activity.draftUpdated'),
        'requirement.created': t('activity.requirementCreated'),
        'requirement.revised': t('activity.requirementRevised'),
        'specification.approved': t('activity.specificationApproved'),
        'document_set.generation_requested': t('activity.documentRequested'),
        'document.content_revised': t('activity.documentRevised'),
        'document.regeneration_requested': t('activity.documentRegenerated'),
        'document_set.deleted': t('activity.documentDeleted'),
        'generation.planned': t('activity.generationPlanned'),
        'generation.cancelled': t('activity.generationCancelled'),
        'generation.retried': t('activity.generationRetried'),
        'generation.preview_requested': t('activity.previewStarted'),
        'generation.preview_stopped': t('activity.previewStopped'),
        'generation.artifact_downloaded': t(
            'activity.generatedSourceDownloaded',
        ),
        'generation.export_created': t('activity.exportCreated'),
        'generation.import_accepted': t('activity.importAccepted'),
        'artifact.downloaded': t('activity.artifactDownloaded'),
    };
    return labels[event] ?? event.replaceAll('.', ' · ').replaceAll('_', ' ');
}

function metadataLabel(key: string): string {
    const labels: Record<string, string> = {
        language: t('activity.meta.language'),
        document_version: t('activity.meta.documentVersion'),
        content_version: t('activity.meta.contentVersion'),
        state: t('activity.meta.state'),
        section_key: t('activity.meta.section'),
        code: t('activity.meta.requirement'),
        revision: t('activity.meta.revision'),
        version: t('activity.meta.version'),
        task: t('activity.meta.task'),
        preset_id: t('activity.meta.preset'),
        preset_version: t('activity.meta.presetVersion'),
        mode: t('activity.meta.mode'),
        kind: t('activity.meta.kind'),
        completeness: t('activity.meta.completeness'),
        expires_at: t('activity.meta.expiresAt'),
        sha256: t('activity.meta.hash'),
        content_hash: t('activity.meta.hash'),
        manifest_hash: t('activity.meta.hash'),
        source_sha256: t('activity.meta.hash'),
        media_type: t('activity.meta.mediaType'),
        byte_size: t('activity.meta.size'),
        decision_id: t('activity.meta.decision'),
        action: t('activity.meta.action'),
        requirement_id: t('activity.meta.requirement'),
        has_proposed_change: t('activity.meta.hasProposal'),
    };

    return labels[key] ?? key.replaceAll('_', ' ');
}

function formatValue(key: string, value: unknown): string {
    const valueText = String(value);
    const translatedValues: Record<string, string> = {
        km: t('activity.value.khmer'),
        en: t('activity.value.english'),
        ordinary: t('activity.value.standard'),
        partial_incomplete: t('activity.value.partialIncomplete'),
        complete: t('activity.value.complete'),
        'source-export': t('activity.value.sourceExport'),
        explain: t('activity.value.explain'),
        find_missing: t('activity.value.findMissing'),
        improve_wording: t('activity.value.improveWording'),
        true: t('activity.value.yes'),
        false: t('activity.value.no'),
    };
    if (translatedValues[valueText]) return translatedValues[valueText];
    if (key.includes('hash') || key.includes('sha256'))
        return `${valueText.slice(0, 12)}…`;
    if (key.endsWith('_id') && valueText.length > 16)
        return `${valueText.slice(0, 12)}…`;

    return valueText.length > 64 ? `${valueText.slice(0, 61)}…` : valueText;
}

function detail(event: ActivityEvent): string {
    const values = Object.entries(event.metadata ?? {})
        .filter(([, value]) =>
            ['string', 'number', 'boolean'].includes(typeof value),
        )
        .slice(0, 4)
        .map(
            ([key, value]) =>
                `${metadataLabel(key)}: ${formatValue(key, value)}`,
        );
    return values.join(' · ');
}

function subjectLabel(subject: string): string {
    const labels: Record<string, string> = {
        project: t('activity.subject.project'),
        source_document: t('activity.subject.source'),
        source_version: t('activity.subject.sourceVersion'),
        source_segment: t('activity.subject.sourceEvidence'),
        clarification_question: t('activity.subject.clarification'),
        requirement: t('activity.subject.requirement'),
        specification_snapshot: t('activity.subject.specification'),
        project_spec_draft: t('activity.subject.specificationDraft'),
        document_set: t('activity.subject.document'),
        document_content_version: t('activity.subject.documentVersion'),
        generation_run: t('activity.subject.generation'),
        generation_preview: t('activity.subject.preview'),
        generation_artifact: t('activity.subject.generatedSource'),
        artifact_version: t('activity.subject.artifact'),
    };

    return labels[subject] ?? subject.replaceAll('_', ' ');
}

async function load(reset = true): Promise<void> {
    if (reset) loading.value = true;
    else loadingMore.value = true;
    error.value = '';
    try {
        const query = new URLSearchParams({ limit: '25' });
        if (!reset && nextCursor.value) query.set('cursor', nextCursor.value);
        const response = await fetch(
            `/api/projects/${project.id}/activity?${query.toString()}`,
            {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            },
        );
        const body = await response.json();
        if (!response.ok)
            throw new Error(body.error?.message ?? t('activity.loadFailed'));
        events.value = reset ? body.data : [...events.value, ...body.data];
        nextCursor.value = body.meta.next_cursor;
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : t('activity.loadFailed');
    } finally {
        loading.value = false;
        loadingMore.value = false;
    }
}

onMounted(() => void load());
</script>

<template>
    <section class="rounded-xl border bg-card p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold">{{ t('activity.title') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('activity.help') }}
                </p>
            </div>
            <button
                class="flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
                :disabled="loading || loadingMore"
                @click="load()"
            >
                <LoaderCircle v-if="loading" class="size-4 animate-spin" />
                <RefreshCw v-else class="size-4" />
                {{ t('common.refresh') }}
            </button>
        </div>

        <p
            v-if="error"
            class="mt-4 rounded-md bg-red-500/10 p-3 text-sm text-red-700"
        >
            {{ error }}
        </p>
        <div
            v-if="loading && !hasEvents"
            class="py-12 text-center text-sm text-muted-foreground"
        >
            {{ t('common.loading') }}
        </div>
        <div
            v-else-if="!hasEvents"
            class="mt-5 rounded-lg border border-dashed p-10 text-center"
        >
            <Clock3 class="mx-auto size-7 text-muted-foreground" />
            <p class="mt-3 text-sm text-muted-foreground">
                {{ t('activity.empty') }}
            </p>
        </div>
        <ol v-else class="mt-5 divide-y">
            <li
                v-for="event in events"
                :key="event.id"
                class="grid gap-2 py-4 sm:grid-cols-[1fr_auto]"
            >
                <div>
                    <p class="font-medium">{{ label(event.event) }}</p>
                    <p
                        v-if="detail(event)"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        {{ detail(event) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ subjectLabel(event.subject_type) }} ·
                        {{ event.subject_id.slice(0, 12) }}
                    </p>
                </div>
                <div
                    class="text-left text-xs text-muted-foreground sm:text-right"
                >
                    <p class="flex items-center gap-1 sm:justify-end">
                        <UserRound class="size-3.5" />
                        {{ event.actor?.name ?? t('activity.system') }}
                    </p>
                    <time :datetime="event.created_at">
                        {{
                            new Date(event.created_at).toLocaleString(
                                locale === 'km' ? 'km-KH' : 'en-US',
                            )
                        }}
                    </time>
                </div>
            </li>
        </ol>
        <button
            v-if="nextCursor"
            class="mt-4 flex w-full items-center justify-center gap-2 rounded-md border px-4 py-2 text-sm"
            :disabled="loadingMore"
            @click="load(false)"
        >
            <LoaderCircle v-if="loadingMore" class="size-4 animate-spin" />
            {{ t('activity.loadMore') }}
        </button>
    </section>
</template>
