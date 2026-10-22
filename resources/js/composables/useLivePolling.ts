import { onMounted, onUnmounted, ref, type Ref } from 'vue';

interface LivePollingOptions {
    active: () => boolean;
    activeInterval?: number;
}

export function useLivePolling(
    refresh: () => Promise<void>,
    options: LivePollingOptions,
): {
    refreshing: Ref<boolean>;
    lastUpdatedAt: Ref<number | null>;
    refreshNow: () => Promise<void>;
} {
    const refreshing = ref(false);
    const lastUpdatedAt = ref<number | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let stopped = true;
    let refreshQueued = false;

    const schedule = () => {
        if (stopped || typeof document === 'undefined' || document.hidden)
            return;
        if (!options.active()) return;
        timer = setTimeout(
            () => void refreshNow(),
            options.activeInterval ?? 1500,
        );
    };

    const refreshNow = async (): Promise<void> => {
        if (stopped) return;
        if (timer) clearTimeout(timer);
        timer = undefined;
        if (refreshing.value) {
            refreshQueued = true;
            return;
        }
        refreshing.value = true;
        try {
            await refresh();
            lastUpdatedAt.value = Date.now();
        } finally {
            refreshing.value = false;
            if (refreshQueued) {
                refreshQueued = false;
                void refreshNow();
            } else {
                schedule();
            }
        }
    };

    const resume = () => {
        if (!document.hidden) void refreshNow();
    };

    onMounted(() => {
        stopped = false;
        document.addEventListener('visibilitychange', resume);
        window.addEventListener('focus', resume);
        void refreshNow();
    });
    onUnmounted(() => {
        stopped = true;
        if (timer) clearTimeout(timer);
        document.removeEventListener('visibilitychange', resume);
        window.removeEventListener('focus', resume);
    });

    return { refreshing, lastUpdatedAt, refreshNow };
}
