<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
defineProps<{ codes: string[] }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('mfa.recoveryTitle')" />
    <main class="auth-page">
        <section class="card form-card">
            <h1>{{ t('mfa.recoveryTitle') }}</h1>
            <p>{{ t('mfa.recoveryIntro') }}</p>
            <ul class="recovery-codes" aria-label="Recovery codes">
                <li v-for="code in codes" :key="code">
                    <code>{{ code }}</code>
                </li>
            </ul>
            <Link class="button" href="/assets">{{ t('mfa.saved') }}</Link>
        </section>
    </main>
</template>
