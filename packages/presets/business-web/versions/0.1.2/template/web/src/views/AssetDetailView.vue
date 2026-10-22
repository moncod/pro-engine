<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { assets, type Asset } from '../api/client';
const route = useRoute(),
    asset = ref<Asset | null>(null),
    error = ref('');
onMounted(async () => {
    try {
        asset.value = await assets.get(String(route.params.id));
    } catch (value) {
        error.value =
            value instanceof Error ? value.message : 'Could not load asset';
    }
});
</script>
<template>
    <main>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-else-if="!asset" class="status" role="status">Loading…</p>
        <template v-else
            ><div class="page-heading">
                <div>
                    <p class="eyebrow">Asset details</p>
                    <h1>{{ asset.name }}</h1>
                    <p class="lede">Review this asset before making changes.</p>
                </div>
                <RouterLink class="button" :to="`/assets/${asset.id}/edit`"
                    >Edit / កែប្រែ</RouterLink
                >
            </div>
            <section class="card">
                <dl class="detail-list">
                    <dt>Asset code</dt>
                    <dd>{{ asset.asset_code }}</dd>
                </dl>
            </section></template
        >
    </main>
</template>
