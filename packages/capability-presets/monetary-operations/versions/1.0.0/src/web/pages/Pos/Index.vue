<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../layouts/AppLayout.vue';

type PosResult = {
    id: string;
    operation_type: string;
    amount: string;
    currency: string;
};
const { t } = useI18n();
const form = reactive({
    operation_type: 'sale',
    related_operation_id: '',
    amount: '',
    currency: 'USD',
});
const processing = ref(false),
    error = ref(''),
    result = ref<PosResult | null>(null);

async function submit() {
    processing.value = true;
    error.value = '';
    result.value = null;
    try {
        const response = await axios.post(
            '/api/v1/pos/operations',
            {
                ...form,
                related_operation_id: form.related_operation_id || null,
            },
            { headers: { 'Idempotency-Key': `web:${crypto.randomUUID()}` } },
        );
        result.value = response.data.data as PosResult;
    } catch (exception) {
        error.value =
            axios.isAxiosError(exception) &&
            typeof exception.response?.data?.message === 'string'
                ? exception.response.data.message
                : t('pos.failed');
    } finally {
        processing.value = false;
    }
}
</script>

<template>
    <Head :title="t('pos.title')" />
    <AppLayout>
        <div class="page-heading">
            <div>
                <h1>{{ t('pos.title') }}</h1>
                <p>{{ t('pos.intro') }}</p>
            </div>
        </div>
        <form class="card form-card" @submit.prevent="submit">
            <label for="operation_type">{{ t('pos.type') }}</label>
            <select id="operation_type" v-model="form.operation_type">
                <option value="sale">{{ t('pos.sale') }}</option>
                <option value="payment">{{ t('pos.payment') }}</option>
                <option value="refund">{{ t('pos.refund') }}</option>
            </select>
            <label for="related_operation_id">{{ t('pos.related') }}</label>
            <input
                id="related_operation_id"
                v-model.trim="form.related_operation_id"
                :disabled="form.operation_type === 'sale'"
            />
            <label for="amount">{{ t('pos.amount') }}</label>
            <input
                id="amount"
                v-model.trim="form.amount"
                inputmode="decimal"
                pattern="(?:0|[1-9][0-9]*)(?:\.[0-9]+)?"
                required
            />
            <label for="currency">{{ t('pos.currency') }}</label>
            <input
                id="currency"
                v-model.trim="form.currency"
                pattern="[A-Z]{3}"
                maxlength="3"
                required
            />
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <button class="button" :disabled="processing">
                {{ processing ? t('pos.processing') : t('pos.submit') }}
            </button>
        </form>
        <section v-if="result" class="card result-card" aria-live="polite">
            <h2>{{ t('pos.recorded') }}</h2>
            <p>{{ result.amount }} {{ result.currency }}</p>
            <code>{{ result.id }}</code>
        </section>
    </AppLayout>
</template>
