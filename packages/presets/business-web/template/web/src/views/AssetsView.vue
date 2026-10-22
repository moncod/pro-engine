<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { assets, type Asset } from '../api/client';
const rows = ref<Asset[]>([]),
    loading = ref(true),
    error = ref(''),
    filter = ref('');
async function load() {
    loading.value = true;
    error.value = '';
    try {
        rows.value = (await assets.list(filter.value)).data;
    } catch (value) {
        error.value =
            value instanceof Error ? value.message : 'Could not load assets';
    } finally {
        loading.value = false;
    }
}
onMounted(load);
</script>
<template>
    <main>
        <div class="page-heading">
            <div>
                <p class="eyebrow">Asset register</p>
                <h1>Assets / ទ្រព្យសម្បត្តិ</h1>
                <p class="lede">
                    Find and manage assets in your assigned province.
                </p>
            </div>
            <RouterLink class="button" to="/assets/new"
                >+ Create / បង្កើត</RouterLink
            >
        </div>
        <section class="card" aria-label="Asset list">
            <form class="search-form" role="search" @submit.prevent="load">
                <div class="field">
                    <label for="filter">Filter / ស្វែងរក</label>
                    <input
                        id="filter"
                        v-model="filter"
                        placeholder="Code or asset name"
                    />
                </div>
                <button type="submit">Search / ស្វែងរក</button>
            </form>
            <p v-if="loading" class="status" role="status">Loading assets…</p>
            <p v-else-if="error" class="error" role="alert">{{ error }}</p>
            <p v-else-if="!rows.length" class="status">
                No assets found / មិនមានទ្រព្យសម្បត្តិ
            </p>
            <ul v-else class="asset-list">
                <li v-for="asset in rows" :key="asset.id">
                    <RouterLink class="asset-link" :to="`/assets/${asset.id}`">
                        <span
                            ><span class="asset-code">{{
                                asset.asset_code
                            }}</span
                            ><span class="asset-name">{{
                                asset.name
                            }}</span></span
                        >
                        <span class="arrow" aria-hidden="true">→</span>
                    </RouterLink>
                </li>
            </ul>
        </section>
    </main>
</template>
