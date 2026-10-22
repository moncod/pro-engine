<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
const { t } = useI18n();
const form = useForm({ code: '' });
const submit = () =>
    form.post('/mfa/challenge', { onFinish: () => form.reset('code') });
</script>

<template>
    <Head :title="t('mfa.challengeTitle')" />
    <main class="auth-page">
        <form class="card form-card" @submit.prevent="submit">
            <h1>{{ t('mfa.challengeTitle') }}</h1>
            <p>{{ t('mfa.challengeIntro') }}</p>
            <label for="mfa-code">{{ t('mfa.codeOrRecovery') }}</label>
            <input
                id="mfa-code"
                v-model="form.code"
                autocomplete="one-time-code"
                required
                autofocus
            />
            <p v-if="form.errors.code" class="error" role="alert">
                {{ form.errors.code }}
            </p>
            <button class="button" :disabled="form.processing">
                {{ form.processing ? t('mfa.verifying') : t('mfa.verify') }}
            </button>
        </form>
    </main>
</template>
