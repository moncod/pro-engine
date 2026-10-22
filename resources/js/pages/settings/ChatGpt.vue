<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Bot, CheckCircle2, RefreshCw, ShieldCheck, Unplug } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/composables/useLocale';
import type { MessageKey } from '@/i18n/messages';

type Model = { slug: string; display_name: string };
type Connection = {
    id: string;
    email: string | null;
    name: string | null;
    connected: boolean;
    expires_at: string | null;
    models: Model[];
    model_selection_mode: 'automatic' | 'manual';
    selected_model: string | null;
    resolved_model: string | null;
    manual_model_unavailable: boolean;
};

const props = defineProps<{
    enabled: boolean;
    connections: Connection[];
    status?: string | null;
    error?: string | null;
}>();

const { locale, t } = useLocale();
const page = usePage();
const queryStatus = computed(() => {
    const query = page.url.split('?')[1] ?? '';
    return new URLSearchParams(query).get('chatgpt');
});
const flashStatusKey = computed<MessageKey | null>(() => {
    const keys: Record<string, MessageKey> = {
        models_refreshed: 'chatgpt.modelsRefreshed',
        model_updated: 'chatgpt.modelUpdated',
        disconnected: 'chatgpt.disconnectedSuccess',
        disconnected_unconfirmed: 'chatgpt.disconnectedUnconfirmed',
    };

    return props.status ? (keys[props.status] ?? null) : null;
});
const flashErrorKey = computed<MessageKey | null>(() => {
    const keys: Record<string, MessageKey> = {
        models_failed: 'chatgpt.modelsFailed',
    };

    return props.error
        ? (keys[props.error] ?? 'chatgpt.connectionFailed')
        : null;
});
function formatExpiry(value: string | null): string | null {
    if (!value) return null;

    return new Intl.DateTimeFormat(locale.value === 'km' ? 'km-KH' : 'en', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
const selectedModels = ref<Record<string, string>>({});
const busyActions = ref<Record<string, 'refresh' | 'save' | 'disconnect'>>({});

function persistedSelection(connection: Connection): string {
    return connection.model_selection_mode === 'automatic'
        ? '__automatic__'
        : (connection.selected_model ?? '');
}

watch(
    () => props.connections,
    (connections) => {
        selectedModels.value = Object.fromEntries(
            connections.map((connection) => [
                connection.id,
                persistedSelection(connection),
            ]),
        );
    },
    { deep: true, immediate: true },
);

function isBusy(connection: Connection): boolean {
    return busyActions.value[connection.id] !== undefined;
}

function isDirty(connection: Connection): boolean {
    return (
        selectedModels.value[connection.id] !== persistedSelection(connection)
    );
}

function connect(): void {
    window.location.assign('/settings/chatgpt/connect');
}

function reconnect(connection: Connection): void {
    window.location.assign(`/settings/chatgpt/${connection.id}/reconnect`);
}

function refreshModels(connection: Connection): void {
    busyActions.value[connection.id] = 'refresh';
    router.post(
        `/settings/chatgpt/${connection.id}/models`,
        {},
        {
            preserveScroll: true,
            onFinish: () => delete busyActions.value[connection.id],
        },
    );
}

function saveModel(connection: Connection): void {
    const selected = selectedModels.value[connection.id];
    if (!selected || !isDirty(connection)) return;
    busyActions.value[connection.id] = 'save';
    router.put(
        `/settings/chatgpt/${connection.id}`,
        {
            mode: selected === '__automatic__' ? 'automatic' : 'manual',
            model: selected === '__automatic__' ? null : selected,
        },
        {
            preserveScroll: true,
            onFinish: () => delete busyActions.value[connection.id],
        },
    );
}

function modelName(connection: Connection, slug: string | null): string {
    if (!slug) return t('chatgpt.noResolvedModel');

    return (
        connection.models.find((model) => model.slug === slug)?.display_name ??
        slug
    );
}

function disconnect(connection: Connection): void {
    if (!window.confirm(t('chatgpt.disconnectConfirm'))) return;
    busyActions.value[connection.id] = 'disconnect';
    router.delete(`/settings/chatgpt/${connection.id}`, {
        preserveScroll: true,
        onFinish: () => delete busyActions.value[connection.id],
    });
}
</script>

<template>
    <Head :title="t('settings.chatgpt')" />

    <h1 class="sr-only">{{ t('settings.chatgpt') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('chatgpt.title')"
            :description="t('chatgpt.description')"
        />

        <div
            v-if="queryStatus === 'connected'"
            role="status"
            aria-live="polite"
            class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-100"
        >
            {{ t('chatgpt.connectedSuccess') }}
        </div>
        <div
            v-if="queryStatus === 'connected_no_models'"
            role="status"
            aria-live="polite"
            class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-100"
        >
            {{ t('chatgpt.connectedNoModels') }}
        </div>
        <div
            v-if="flashStatusKey"
            role="status"
            aria-live="polite"
            class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-100"
        >
            {{ t(flashStatusKey) }}
        </div>
        <div
            v-if="queryStatus === 'failed' || flashErrorKey"
            role="alert"
            class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:bg-red-950/30 dark:text-red-100"
        >
            {{ t(flashErrorKey ?? 'chatgpt.connectionFailed') }}
        </div>
        <div v-if="!enabled" class="rounded-lg border p-4 text-sm">
            {{ t('chatgpt.disabled') }}
        </div>

        <div
            v-for="connection in connections"
            :key="connection.id"
            class="space-y-4 rounded-xl border p-5"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex gap-3">
                    <div
                        class="rounded-xl bg-emerald-100 p-2 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200"
                    >
                        <CheckCircle2 class="size-5" />
                    </div>
                    <div>
                        <p class="font-medium">{{ t('chatgpt.connected') }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ t('chatgpt.connectedAs') }}
                            {{
                                connection.name ||
                                connection.email ||
                                t('chatgpt.unknownAccount')
                            }}
                        </p>
                        <p
                            class="text-sm text-emerald-700 dark:text-emerald-300"
                        >
                            {{ t('chatgpt.planEnabled') }}
                        </p>
                        <p
                            v-if="formatExpiry(connection.expires_at)"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('chatgpt.accessExpires') }}
                            {{ formatExpiry(connection.expires_at) }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="isBusy(connection)"
                        @click="reconnect(connection)"
                    >
                        <RefreshCw class="size-4" />{{ t('chatgpt.reconnect') }}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        :disabled="isBusy(connection)"
                        @click="disconnect(connection)"
                    >
                        <Unplug class="size-4" />{{ t('chatgpt.disconnect') }}
                    </Button>
                </div>
            </div>

            <div
                v-if="connection.models.length"
                class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start"
            >
                <div class="grid gap-2">
                    <Label :for="`model-${connection.id}`">{{
                        t('chatgpt.model')
                    }}</Label>
                    <select
                        :id="`model-${connection.id}`"
                        v-model="selectedModels[connection.id]"
                        :aria-describedby="
                            selectedModels[connection.id] === '__automatic__' ||
                            (connection.manual_model_unavailable &&
                                selectedModels[connection.id] ===
                                    connection.selected_model)
                                ? `model-help-${connection.id}`
                                : undefined
                        "
                        :disabled="isBusy(connection)"
                        class="h-10 w-full rounded-md border bg-background px-3 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <option
                            v-if="connection.manual_model_unavailable"
                            :value="connection.selected_model ?? ''"
                            disabled
                        >
                            {{ connection.selected_model }} —
                            {{ t('chatgpt.unavailable') }}
                        </option>
                        <option value="__automatic__">
                            {{ t('chatgpt.automaticRecommended') }}
                        </option>
                        <option
                            v-for="model in connection.models"
                            :key="model.slug"
                            :value="model.slug"
                        >
                            {{ model.display_name }}
                        </option>
                    </select>
                    <p
                        v-if="selectedModels[connection.id] === '__automatic__'"
                        :id="`model-help-${connection.id}`"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('chatgpt.currentlyUses') }}
                        {{ modelName(connection, connection.resolved_model) }}
                    </p>
                    <p
                        v-if="
                            connection.manual_model_unavailable &&
                            selectedModels[connection.id] ===
                                connection.selected_model
                        "
                        :id="`model-help-${connection.id}`"
                        role="status"
                        class="text-xs text-amber-700 dark:text-amber-300"
                    >
                        {{ t('chatgpt.manualModelUnavailable') }}
                        {{ modelName(connection, connection.resolved_model) }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2 sm:pt-7">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="isBusy(connection)"
                        @click="refreshModels(connection)"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{
                                'animate-spin':
                                    busyActions[connection.id] === 'refresh',
                            }"
                        />{{ t('chatgpt.refreshModels') }}
                    </Button>
                    <Button
                        type="button"
                        :disabled="isBusy(connection) || !isDirty(connection)"
                        @click="saveModel(connection)"
                    >
                        {{ t('chatgpt.saveModel') }}
                    </Button>
                </div>
            </div>
            <div
                v-else
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted p-3 text-sm"
            >
                <span>{{ t('chatgpt.noModels') }}</span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="isBusy(connection)"
                    @click="refreshModels(connection)"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{
                            'animate-spin':
                                busyActions[connection.id] === 'refresh',
                        }"
                    />{{ t('chatgpt.refreshModels') }}
                </Button>
            </div>
        </div>

        <Button
            v-if="enabled && !connections.length"
            type="button"
            class="w-full sm:w-auto"
            @click="connect"
        >
            <Bot class="size-4" />{{ t('chatgpt.connect') }}
        </Button>

        <p class="flex gap-2 text-xs text-muted-foreground">
            <ShieldCheck class="mt-0.5 size-4 shrink-0" />{{
                t('chatgpt.security')
            }}
        </p>
    </div>
</template>
