<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    FileSearch,
    FileText,
    FolderKanban,
    History,
    ListChecks,
    Settings2,
    Target,
} from '@lucide/vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { computed, onMounted, provide, reactive, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';
import type { MessageKey } from '@/i18n/messages';
import { dashboard } from '@/routes';

interface Project {
    id: string;
    name: string;
    description: string | null;
    status: string;
    draft_version: number;
    workspace: { id: string; name: string };
}
const props = defineProps<{ project: Project; currentUserRoles: string[] }>();
const project = reactive({ ...props.project });
provide('project', project);
provide('currentUserRoles', props.currentUserRoles);
const { t } = useLocale();

const sectionDefinitions: Array<{
    to: string;
    key: MessageKey;
    icon: typeof FileSearch;
}> = [
    { to: '/source', key: 'nav.source', icon: FileSearch },
    { to: '/target', key: 'nav.generationTarget', icon: Target },
    { to: '/requirements', key: 'nav.requirements', icon: ListChecks },
    { to: '/documents', key: 'nav.documents', icon: FileText },
    { to: '/generation', key: 'nav.generation', icon: FolderKanban },
    { to: '/activity', key: 'nav.activity', icon: History },
    { to: '/settings', key: 'nav.settings', icon: Settings2 },
];
const sections = computed(() =>
    sectionDefinitions.map((section) => ({
        ...section,
        label: t(section.key),
    })),
);
const workspaceRouter = useRouter();
const workspaceRoute = useRoute();
const workspaceMounted = ref(false);

onMounted(async () => {
    // Inertia can navigate from the dashboard to a URL containing a hash
    // without emitting a browser hashchange event. The workspace router is
    // already alive at that point, so explicitly honor the requested section.
    const requestedSection = window.location.hash.slice(1);
    if (
        requestedSection &&
        sectionDefinitions.some((section) => section.to === requestedSection) &&
        workspaceRouter.currentRoute.value.path !== requestedSection
    ) {
        await workspaceRouter.replace(requestedSection);
    }
    workspaceMounted.value = true;
});
const statusLabel = computed(() => {
    const key = `dashboard.status.${project.status}` as MessageKey;
    return t(key);
});
</script>

<template>
    <Head :title="project.name" />
    <div class="flex flex-1 flex-col gap-6 p-5 md:p-8">
        <header>
            <Link
                :href="dashboard()"
                class="text-sm text-muted-foreground hover:text-foreground"
                >← {{ t('project.all') }}</Link
            >
            <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-emerald-700">
                        {{ project.workspace.name }}
                    </p>
                    <h1 class="text-3xl font-semibold tracking-tight">
                        {{ project.name }}
                    </h1>
                    <p
                        v-if="project.description"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        {{ project.description }}
                    </p>
                </div>
                <span
                    class="rounded-full border px-3 py-1 text-xs font-medium capitalize"
                    >{{ statusLabel }}</span
                >
            </div>
        </header>
        <div
            v-if="project.status === 'archived'"
            role="status"
            class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950"
        >
            <strong>{{ t('project.archivedBannerTitle') }}</strong>
            <span class="ml-1">{{ t('project.archivedBannerHelp') }}</span>
        </div>
        <div class="relative -mx-5 md:mx-0">
            <nav
                :aria-label="t('project.workspaceNav')"
                class="flex snap-x snap-mandatory gap-2 overflow-x-auto border-b px-5 pb-3 md:px-0"
            >
                <RouterLink
                    v-for="section in sections"
                    :key="section.to"
                    :to="section.to"
                    class="flex shrink-0 snap-start items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                    :class="{
                        '!bg-emerald-600 !text-white hover:!bg-emerald-700 hover:!text-white focus-visible:!bg-emerald-700 focus-visible:!text-white':
                            workspaceMounted &&
                            workspaceRoute.path === section.to,
                    }"
                    ><component :is="section.icon" class="size-4" />{{
                        section.label
                    }}</RouterLink
                >
            </nav>
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 right-0 w-10 bg-gradient-to-l from-background to-transparent lg:hidden"
            />
            <p
                class="px-5 pt-1 text-right text-xs text-muted-foreground lg:hidden"
            >
                {{ t('project.swipeNav') }} →
            </p>
        </div>
        <RouterView v-if="workspaceMounted" />
        <p v-else role="status" class="text-sm text-muted-foreground">
            {{ t('common.loading') }}
        </p>
    </div>
</template>
