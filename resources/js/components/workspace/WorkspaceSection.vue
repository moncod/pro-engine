<script setup lang="ts">
import { Construction } from '@lucide/vue';

defineProps<{ title: string; description: string; state: string }>();
</script>

<template>
    <section class="rounded-xl border bg-card p-6 shadow-sm">
        <div class="flex items-start gap-4">
            <div class="rounded-lg bg-amber-500/10 p-2.5 text-amber-700">
                <Construction class="size-5" />
            </div>
            <div>
                <h2 class="text-xl font-semibold">{{ title }}</h2>
                <p
                    class="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground"
                >
                    {{ description }}
                </p>
                <p
                    class="mt-4 inline-flex rounded-full border bg-muted px-3 py-1 text-xs font-medium"
                >
                    {{ state }}
                </p>
            </div>
        </div>
    </section>
</template>
