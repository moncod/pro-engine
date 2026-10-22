<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { useLocale } from '@/composables/useLocale';

defineProps<{
    active: boolean;
    label?: string;
    progress?: number;
    lastUpdatedAt?: number | null;
}>();
const { t } = useLocale();
</script>

<template>
    <div
        v-if="active"
        role="status"
        aria-live="polite"
        class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-blue-950"
    >
        <div class="flex items-center gap-2 text-sm font-medium">
            <LoaderCircle class="size-4 shrink-0 animate-spin" />
            <span>{{ label || t('process.inProgress') }}</span>
        </div>
        <div
            v-if="progress !== undefined"
            class="mt-2 h-1.5 overflow-hidden rounded bg-blue-100"
        >
            <div
                class="h-full bg-blue-600 transition-all duration-500"
                :style="{ width: `${progress}%` }"
            />
        </div>
        <p class="mt-1.5 text-xs text-blue-800">
            {{ t('process.autoUpdate') }}
            <span v-if="lastUpdatedAt">
                · {{ t('process.lastUpdated') }}
                {{ new Date(lastUpdatedAt).toLocaleTimeString() }}
            </span>
        </p>
    </div>
</template>
