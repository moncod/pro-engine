<script setup lang="ts">
import {
    Archive,
    ArchiveRestore,
    LoaderCircle,
    Save,
    Trash2,
} from '@lucide/vue';
import { computed, inject, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

interface Project {
    id: string;
    name: string;
    description: string | null;
    status: string;
}

const project = inject<Project>('project')!;
const roles = inject<string[]>('currentUserRoles', []);
const { t } = useLocale();
const name = ref(project.name);
const description = ref(project.description ?? '');
const confirmation = ref('');
const saving = ref(false);
const deleting = ref(false);
const changingArchive = ref(false);
const error = ref('');
const saved = ref(false);
const canEdit = computed(
    () => roles.includes('editor') && project.status !== 'archived',
);
const canDelete = computed(() => roles.includes('owner'));
const canManageArchive = computed(() => roles.includes('owner'));

function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

async function save(): Promise<void> {
    saving.value = true;
    saved.value = false;
    error.value = '';
    try {
        const response = await fetch(`/api/projects/${project.id}`, {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({
                name: name.value,
                description: description.value || null,
            }),
        });
        const body = await response.json();
        if (!response.ok)
            throw new Error(body.error?.message ?? t('project.saveFailed'));
        project.name = body.data.name;
        project.description = body.data.description;
        confirmation.value = '';
        saved.value = true;
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : t('project.saveFailed');
    } finally {
        saving.value = false;
    }
}

async function remove(): Promise<void> {
    if (confirmation.value !== project.name) return;
    deleting.value = true;
    error.value = '';
    try {
        const response = await fetch(`/api/projects/${project.id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({ confirmation: confirmation.value }),
        });
        const body = await response.json();
        if (!response.ok)
            throw new Error(body.error?.message ?? t('project.deleteFailed'));
        window.location.assign('/dashboard');
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : t('project.deleteFailed');
        deleting.value = false;
    }
}

async function changeArchiveState(): Promise<void> {
    if (!canManageArchive.value) return;
    changingArchive.value = true;
    error.value = '';
    saved.value = false;
    const action = project.status === 'archived' ? 'restore' : 'archive';
    try {
        const response = await fetch(`/api/projects/${project.id}/${action}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
        });
        const body = await response.json();
        if (!response.ok)
            throw new Error(body.error?.message ?? t('project.archiveFailed'));
        project.status = body.data.status;
    } catch (cause) {
        error.value =
            cause instanceof Error ? cause.message : t('project.archiveFailed');
    } finally {
        changingArchive.value = false;
    }
}
</script>

<template>
    <section class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <form
            class="rounded-xl border bg-card p-5 shadow-sm"
            @submit.prevent="save"
        >
            <h2 class="text-xl font-semibold">{{ t('project.settings') }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ t('project.settingsHelp') }}
            </p>
            <fieldset :disabled="!canEdit || saving" class="mt-5 space-y-4">
                <label class="block text-sm font-medium">
                    {{ t('dashboard.projectName') }}
                    <input
                        v-model="name"
                        required
                        maxlength="160"
                        class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                    />
                </label>
                <label class="block text-sm font-medium">
                    {{ t('dashboard.descriptionLabel') }}
                    <textarea
                        v-model="description"
                        rows="5"
                        maxlength="2000"
                        class="mt-1.5 w-full rounded-md border bg-background p-3"
                    />
                </label>
                <button
                    v-if="canEdit"
                    class="flex items-center gap-2 rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                    :disabled="saving"
                >
                    <LoaderCircle v-if="saving" class="size-4 animate-spin" />
                    <Save v-else class="size-4" />
                    {{ saving ? t('common.saving') : t('common.save') }}
                </button>
                <p v-else class="text-sm text-muted-foreground">
                    {{
                        project.status === 'archived'
                            ? t('project.archivedReadOnly')
                            : t('project.readOnly')
                    }}
                </p>
                <p v-if="saved" class="text-sm text-emerald-700">
                    {{ t('project.saved') }}
                </p>
            </fieldset>
        </form>

        <div class="space-y-5">
            <aside
                class="rounded-xl border border-amber-300 bg-card p-5 shadow-sm"
            >
                <h2 class="font-semibold text-amber-900">
                    {{
                        project.status === 'archived'
                            ? t('project.restoreTitle')
                            : t('project.archiveTitle')
                    }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{
                        project.status === 'archived'
                            ? t('project.restoreHelp')
                            : t('project.archiveHelp')
                    }}
                </p>
                <button
                    v-if="canManageArchive"
                    type="button"
                    class="mt-4 flex items-center gap-2 rounded-md border border-amber-400 bg-amber-50 px-4 py-2 text-sm font-medium text-amber-950 disabled:opacity-40"
                    :disabled="changingArchive || deleting"
                    @click="changeArchiveState"
                >
                    <LoaderCircle
                        v-if="changingArchive"
                        class="size-4 animate-spin"
                    />
                    <ArchiveRestore
                        v-else-if="project.status === 'archived'"
                        class="size-4"
                    />
                    <Archive v-else class="size-4" />
                    {{
                        changingArchive
                            ? t('common.loading')
                            : project.status === 'archived'
                              ? t('project.restoreAction')
                              : t('project.archiveAction')
                    }}
                </button>
                <p v-else class="mt-4 text-sm text-muted-foreground">
                    {{ t('project.archiveOwnerOnly') }}
                </p>
            </aside>

            <aside
                class="rounded-xl border border-red-300 bg-card p-5 shadow-sm"
            >
                <h2 class="font-semibold text-red-800">
                    {{ t('project.deleteTitle') }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{ t('project.deleteHelp') }}
                </p>
                <template v-if="canDelete">
                    <label class="mt-4 block text-sm font-medium">
                        {{ t('project.typeName') }}
                        <input
                            v-model="confirmation"
                            class="mt-1.5 w-full rounded-md border bg-background px-3 py-2"
                            :placeholder="project.name"
                            autocomplete="off"
                        />
                    </label>
                    <button
                        type="button"
                        class="mt-4 flex items-center gap-2 rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-40"
                        :disabled="deleting || confirmation !== project.name"
                        @click="remove"
                    >
                        <LoaderCircle
                            v-if="deleting"
                            class="size-4 animate-spin"
                        />
                        <Trash2 v-else class="size-4" />
                        {{
                            deleting
                                ? t('project.deleting')
                                : t('project.deleteAction')
                        }}
                    </button>
                </template>
                <p v-else class="mt-4 text-sm text-muted-foreground">
                    {{ t('project.ownerOnly') }}
                </p>
                <p v-if="error" class="mt-4 text-sm text-destructive">
                    {{ error }}
                </p>
            </aside>
        </div>
    </section>
</template>
