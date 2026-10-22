<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
const { t } = useI18n();
const form = useForm({ email: '', password: '' });
const submit = () =>
    form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head :title="t('auth.title')" />
    <main class="auth-page">
        <form class="card form-card" @submit.prevent="submit">
            <h1>{{ t('auth.title') }}</h1>
            <p>{{ t('auth.intro') }}</p>
            <label for="email">{{ t('auth.email') }}</label>
            <input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="username"
                required
                autofocus
            />
            <p v-if="form.errors.email" class="error" role="alert">
                {{ form.errors.email }}
            </p>
            <label for="password">{{ t('auth.password') }}</label>
            <input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                required
            />
            <button class="button" :disabled="form.processing">
                {{ form.processing ? t('auth.submitting') : t('auth.submit') }}
            </button>
        </form>
    </main>
</template>
