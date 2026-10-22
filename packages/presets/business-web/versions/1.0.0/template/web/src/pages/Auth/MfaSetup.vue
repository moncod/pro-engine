<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
defineProps<{ secret: string; provisioningUri: string }>();
const { t } = useI18n();
const form = useForm({ code: '' });
const submit = () =>
    form.post('/mfa/setup', { onFinish: () => form.reset('code') });
</script>

<template>
    <Head :title="t('mfa.setupTitle')" />
    <main class="auth-page">
        <form class="card form-card" @submit.prevent="submit">
            <h1>{{ t('mfa.setupTitle') }}</h1>
            <p>{{ t('mfa.setupIntro') }}</p>
            <a class="button secondary" :href="provisioningUri">{{
                t('mfa.openAuthenticator')
            }}</a>
            <label for="mfa-secret">{{ t('mfa.secret') }}</label>
            <code id="mfa-secret" class="secret" tabindex="0">{{
                secret
            }}</code>
            <label for="mfa-code">{{ t('mfa.code') }}</label>
            <input
                id="mfa-code"
                v-model="form.code"
                inputmode="numeric"
                autocomplete="one-time-code"
                pattern="[0-9]{6}"
                required
                autofocus
            />
            <p v-if="form.errors.code" class="error" role="alert">
                {{ form.errors.code }}
            </p>
            <button class="button" :disabled="form.processing">
                {{ form.processing ? t('mfa.verifying') : t('mfa.enable') }}
            </button>
        </form>
    </main>
</template>
