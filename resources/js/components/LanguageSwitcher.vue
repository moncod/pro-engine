<script setup lang="ts">
import { Languages } from '@lucide/vue';
import { useLocale } from '@/composables/useLocale';
import type { Locale } from '@/i18n/messages';

const { locale, setLocale, t } = useLocale();

function changeLanguage(event: Event): void {
    setLocale((event.target as HTMLSelectElement).value as Locale);
}
</script>

<template>
    <label class="relative flex items-center gap-2 text-sm">
        <Languages class="size-4 shrink-0 text-muted-foreground" />
        <span class="sr-only">{{ t('language.label') }}</span>
        <select
            :value="locale"
            class="h-9 rounded-md border bg-background px-2 text-sm outline-none focus:ring-2 focus:ring-ring"
            :aria-label="t('language.label')"
            @change="changeLanguage"
        >
            <option value="en">🇬🇧 English</option>
            <option value="km">🇰🇭 ខ្មែរ</option>
        </select>
    </label>
</template>
