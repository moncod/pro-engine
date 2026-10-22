<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../layouts/AppLayout.vue';
type Asset = {
    id: string;
    asset_code: string;
    name: string;
    description: string | null;
    acquired_on: string | null;
};
const props = defineProps<{ asset: Asset | null }>(),
    { t } = useI18n();
const form = useForm({
    asset_code: props.asset?.asset_code ?? '',
    name: props.asset?.name ?? '',
    description: props.asset?.description ?? '',
    acquired_on: props.asset?.acquired_on ?? '',
});
const submit = () =>
    props.asset ? form.put(`/assets/${props.asset.id}`) : form.post('/assets');
</script>

<template>
    <Head :title="asset ? t('assets.edit') : t('assets.create')" />
    <AppLayout
        ><div class="page-heading">
            <h1>{{ asset ? t('assets.edit') : t('assets.create') }}</h1>
        </div>
        <form class="card form-card" @submit.prevent="submit">
            <label for="asset_code">{{ t('assets.code') }}</label
            ><input
                id="asset_code"
                v-model="form.asset_code"
                maxlength="80"
                required
            />
            <p v-if="form.errors.asset_code" class="error" role="alert">
                {{ form.errors.asset_code }}
            </p>
            <label for="name">{{ t('assets.name') }}</label
            ><input id="name" v-model="form.name" maxlength="200" required />
            <p v-if="form.errors.name" class="error" role="alert">
                {{ form.errors.name }}
            </p>
            <label for="description">{{ t('assets.description') }}</label
            ><textarea
                id="description"
                v-model="form.description"
                maxlength="5000"
            />
            <label for="acquired_on">{{ t('assets.acquiredOn') }}</label
            ><input id="acquired_on" v-model="form.acquired_on" type="date" />
            <button class="button" :disabled="form.processing">
                {{ form.processing ? t('assets.saving') : t('assets.save') }}
            </button>
        </form></AppLayout
    >
</template>
