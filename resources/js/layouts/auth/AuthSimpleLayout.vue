<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="auth-light relative flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
    >
        <LanguageSwitcher class="absolute top-4 right-4" />
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-2 font-medium"
                    >
                        <div
                            class="mb-1 flex h-9 w-9 items-center justify-center rounded-md"
                        >
                            <AppLogoIcon
                                class="size-9 fill-current text-emerald-700"
                            />
                        </div>
                        <span class="sr-only">{{ title }}</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>

<style scoped>
.auth-light {
    color-scheme: light;
    --background: oklch(0.99 0.005 160);
    --foreground: oklch(0.22 0.025 160);
    --card: oklch(1 0 0);
    --card-foreground: oklch(0.22 0.025 160);
    --primary: oklch(0.49 0.13 160);
    --primary-foreground: oklch(0.99 0 0);
    --border: oklch(0.88 0.035 160);
    --input: oklch(0.88 0.035 160);
    --ring: oklch(0.55 0.14 160);
    --muted-foreground: oklch(0.48 0.025 160);
}

.auth-light :deep(input) {
    border-color: oklch(0.82 0.055 160);
    background-color: white;
}

.auth-light :deep(input:focus-visible) {
    border-color: oklch(0.55 0.14 160);
    --tw-ring-color: oklch(0.55 0.14 160 / 25%);
}

.auth-light :deep(a) {
    color: oklch(0.44 0.13 160);
}
</style>
