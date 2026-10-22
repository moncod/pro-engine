<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../layouts/AppLayout.vue';
type Asset = {
    id: string;
    asset_code: string;
    name: string;
    acquired_on: string | null;
};
const props = defineProps<{
    assets: {
        data: Asset[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { filter: string };
    can: { create: boolean };
}>();
const filter = ref(props.filters.filter),
    { t } = useI18n();
const search = () =>
    router.get(
        '/assets',
        { filter: filter.value },
        { preserveState: true, replace: true },
    );
</script>

<template>
    <Head :title="t('assets.title')" />
    <AppLayout
        ><div class="page-heading">
            <div>
                <h1>{{ t('assets.title') }}</h1>
                <p>{{ t('assets.intro') }}</p>
            </div>
            <Link v-if="can.create" class="button" href="/assets/create">{{
                t('assets.create')
            }}</Link>
        </div>
        <section class="card">
            <form class="search" role="search" @submit.prevent="search">
                <label for="filter">{{ t('assets.filter') }}</label
                ><input id="filter" v-model="filter" /><button class="button">
                    {{ t('assets.search') }}
                </button>
            </form>
            <p v-if="!assets.data.length" role="status">
                {{ t('assets.empty') }}
            </p>
            <div v-else class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>{{ t('assets.code') }}</th>
                            <th>{{ t('assets.name') }}</th>
                            <th>{{ t('assets.acquiredOn') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="asset in assets.data" :key="asset.id">
                            <td>
                                <Link :href="`/assets/${asset.id}/edit`">{{
                                    asset.asset_code
                                }}</Link>
                            </td>
                            <td>{{ asset.name }}</td>
                            <td>{{ asset.acquired_on || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav class="pagination" aria-label="Pagination">
                <Link
                    v-if="assets.prev_page_url"
                    :href="assets.prev_page_url"
                    preserve-scroll
                    >{{ t('common.previous') }}</Link
                ><span v-else aria-disabled="true">{{
                    t('common.previous')
                }}</span
                ><Link
                    v-if="assets.next_page_url"
                    :href="assets.next_page_url"
                    preserve-scroll
                    >{{ t('common.next') }}</Link
                ><span v-else aria-disabled="true">{{ t('common.next') }}</span>
            </nav>
        </section>
    </AppLayout>
</template>
