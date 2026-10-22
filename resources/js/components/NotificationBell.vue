<script setup lang="ts">
import { Bell, CheckCheck, LoaderCircle } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';
import type { MessageKey } from '@/i18n/messages';

interface ProjectNotification {
    id: string;
    project_id: string;
    title_key: MessageKey;
    message_key: MessageKey;
    data: { section?: string };
    read_at: string | null;
    created_at: string;
}

const { locale, t } = useLocale();
const notifications = ref<ProjectNotification[]>([]);
const unreadCount = ref(0);
const loading = ref(false);
const panel = ref<HTMLDetailsElement | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;
const countLabel = computed(() => Math.min(unreadCount.value, 99));

function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

async function load(): Promise<void> {
    if (loading.value || document.hidden) return;
    loading.value = true;
    try {
        const response = await fetch('/api/notifications', {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) return;
        const body = await response.json();
        notifications.value = body.data;
        unreadCount.value = body.meta.unread_count;
    } finally {
        loading.value = false;
    }
}

async function markAllRead(): Promise<void> {
    await fetch('/api/notifications/read', {
        method: 'PUT',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
    });
    notifications.value = notifications.value.map((item) => ({
        ...item,
        read_at: item.read_at ?? new Date().toISOString(),
    }));
    unreadCount.value = 0;
}

async function openNotification(item: ProjectNotification): Promise<void> {
    if (!item.read_at) {
        const response = await fetch(`/api/notifications/${item.id}/read`, {
            method: 'PUT',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        });
        if (response.ok) {
            item.read_at = new Date().toISOString();
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        }
    }
    if (panel.value) panel.value.open = false;
    const section = item.data.section ?? 'activity';
    window.location.assign(`/projects/${item.project_id}#/${section}`);
}

onMounted(() => {
    void load();
    timer = setInterval(() => void load(), 30_000);
    window.addEventListener('focus', load);
});
onUnmounted(() => {
    if (timer) clearInterval(timer);
    window.removeEventListener('focus', load);
});
</script>

<template>
    <details ref="panel" class="group relative" @toggle="load">
        <summary
            class="relative flex size-9 cursor-pointer list-none items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-label="t('notifications.title')"
        >
            <Bell class="size-5" />
            <span
                v-if="unreadCount"
                class="absolute -top-1 -right-1 min-w-4 rounded-full bg-red-600 px-1 text-center text-[10px] leading-4 font-semibold text-white"
                >{{ countLabel }}</span
            >
        </summary>
        <div
            class="absolute right-0 z-50 mt-2 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-xl border bg-popover text-popover-foreground shadow-xl"
        >
            <div class="flex items-center justify-between border-b px-4 py-3">
                <div>
                    <p class="font-semibold">{{ t('notifications.title') }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ unreadCount }} {{ t('notifications.unread') }}
                    </p>
                </div>
                <button
                    v-if="unreadCount"
                    class="flex cursor-pointer items-center gap-1 rounded-md px-2 py-1 text-xs hover:bg-accent"
                    @click="markAllRead"
                >
                    <CheckCheck class="size-3.5" />
                    {{ t('notifications.markAllRead') }}
                </button>
            </div>
            <div class="max-h-96 overflow-y-auto">
                <div
                    v-if="loading && !notifications.length"
                    class="p-8 text-center"
                >
                    <LoaderCircle class="mx-auto size-5 animate-spin" />
                </div>
                <p
                    v-else-if="!notifications.length"
                    class="p-8 text-center text-sm text-muted-foreground"
                >
                    {{ t('notifications.empty') }}
                </p>
                <button
                    v-for="item in notifications"
                    v-else
                    :key="item.id"
                    class="block w-full cursor-pointer border-b px-4 py-3 text-left last:border-0 hover:bg-accent/60"
                    :class="{ 'bg-blue-50 dark:bg-blue-950/20': !item.read_at }"
                    @click="openNotification(item)"
                >
                    <span class="block text-sm font-medium">{{
                        t(item.title_key)
                    }}</span>
                    <span class="mt-0.5 block text-xs text-muted-foreground">{{
                        t(item.message_key)
                    }}</span>
                    <time
                        class="mt-1 block text-[11px] text-muted-foreground"
                        :datetime="item.created_at"
                    >
                        {{
                            new Date(item.created_at).toLocaleString(
                                locale === 'km' ? 'km-KH' : 'en-US',
                            )
                        }}
                    </time>
                </button>
            </div>
        </div>
    </details>
</template>
