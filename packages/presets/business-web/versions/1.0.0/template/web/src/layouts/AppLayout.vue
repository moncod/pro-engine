<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { watch } from 'vue';
type AppPageProps = {
    auth?: { user?: { id: string; name: string; email: string } | null };
    locale?: 'en' | 'km';
};
const page = usePage<AppPageProps>(),
    { locale, t } = useI18n();
watch(
    () => page.props.locale,
    (value) => {
        locale.value = value === 'km' ? 'km' : 'en';
    },
    { immediate: true },
);
function switchLocale() {
    const next = locale.value === 'en' ? 'km' : 'en';
    router.post('/locale', { locale: next }, { preserveScroll: true });
}
</script>

<template>
    <div class="app-shell">
        <header class="topbar">
            <Link href="/assets" class="brand">{{ t('app.name') }}</Link>
            <nav aria-label="Account and language">
                <button
                    type="button"
                    class="button secondary"
                    @click="switchLocale"
                >
                    {{ t('app.language') }} ·
                    {{ locale === 'en' ? 'ខ្មែរ' : 'English' }}
                </button>
                <Link
                    v-if="page.props.auth?.user"
                    href="/logout"
                    method="post"
                    as="button"
                    class="button secondary"
                    >{{ t('app.signOut') }}</Link
                >
            </nav>
        </header>
        <main class="page"><slot /></main>
    </div>
</template>
