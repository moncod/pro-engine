<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { ref } from 'vue';
import type { Locale } from '@/i18n/messages';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/composables/useLocale';
import { register } from '@/routes';
import { store as loginStore } from '@/routes/login';
import { request as passwordRequest } from '@/routes/password';

const { locale, setLocale, t } = useLocale();
const localeRevision = ref(0);

function changeLocale(value: Locale): void {
    setLocale(value);
    localeRevision.value += 1;
}
</script>

<template>
    <Head :title="t('welcome.title')" />

    <main
        class="welcome-light flex min-h-screen items-center justify-center bg-slate-50 px-4 py-8 text-slate-950"
    >
        <div :key="`${locale}-${localeRevision}`" class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-between gap-4">
                <div class="flex items-center gap-2.5">
                    <AppLogoIcon class-name="size-10" />
                    <div>
                        <p class="font-bold tracking-tight">TOR2Build</p>
                        <p class="text-xs text-slate-500">
                            {{ t('welcome.brandTagline') }}
                        </p>
                    </div>
                </div>

                <div
                    class="flex items-center gap-1 rounded-lg border border-slate-200 bg-white p-1 shadow-sm"
                >
                    <button
                        type="button"
                        class="cursor-pointer rounded-md px-2.5 py-1.5 text-xs font-semibold transition"
                        :class="
                            locale === 'en'
                                ? 'bg-emerald-700 text-white'
                                : 'text-slate-600 hover:bg-slate-100'
                        "
                        @click="changeLocale('en')"
                    >
                        🇬🇧 EN
                    </button>
                    <button
                        type="button"
                        class="cursor-pointer rounded-md px-2.5 py-1.5 text-xs font-semibold transition"
                        :class="
                            locale === 'km'
                                ? 'bg-emerald-700 text-white'
                                : 'text-slate-600 hover:bg-slate-100'
                        "
                        @click="changeLocale('km')"
                    >
                        🇰🇭 ខ្មែរ
                    </button>
                </div>
            </div>

            <section
                class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8"
                :aria-label="t('welcome.accessAccount')"
            >
                <div class="mb-6 text-center">
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ t('auth.loginTitle') }}
                    </h1>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ t('welcome.loginHelp') }}
                    </p>
                </div>

                <Form
                    v-bind="loginStore.form()"
                    :reset-on-success="['password']"
                    v-slot="{ errors, processing }"
                    class="grid gap-5"
                >
                    <div class="grid gap-2">
                        <Label for="welcome-email">{{ t('auth.email') }}</Label>
                        <Input
                            id="welcome-email"
                            name="email"
                            type="email"
                            autocomplete="email"
                            required
                            autofocus
                            placeholder="email@example.com"
                            class="h-11"
                        />
                        <InputError :message="errors.email" />
                    </div>

                    <div class="grid gap-2">
                        <div class="flex items-center justify-between gap-4">
                            <Label for="welcome-password">{{
                                t('auth.password')
                            }}</Label>
                            <Link
                                :href="passwordRequest()"
                                class="text-xs font-semibold text-emerald-700 hover:underline"
                            >
                                {{ t('auth.forgot') }}
                            </Link>
                        </div>
                        <PasswordInput
                            id="welcome-password"
                            name="password"
                            autocomplete="current-password"
                            required
                            class="h-11"
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <Label
                        for="welcome-remember"
                        class="flex cursor-pointer items-center gap-3 text-sm text-slate-600"
                    >
                        <Checkbox id="welcome-remember" name="remember" />
                        {{ t('auth.remember') }}
                    </Label>

                    <Button
                        type="submit"
                        class="h-11 w-full cursor-pointer !bg-emerald-700 text-white hover:!bg-emerald-800"
                        :disabled="processing"
                        data-test="welcome-login-button"
                    >
                        <Spinner v-if="processing" />
                        {{
                            processing
                                ? t('auth.authenticating')
                                : t('auth.login')
                        }}
                        <ArrowRight v-if="!processing" class="ml-1 size-4" />
                    </Button>
                </Form>

                <div class="my-6 flex items-center gap-3" aria-hidden="true">
                    <span class="h-px flex-1 bg-slate-200" />
                    <span class="text-xs text-slate-400">{{
                        t('common.orYouCan')
                    }}</span>
                    <span class="h-px flex-1 bg-slate-200" />
                </div>

                <Link
                    :href="register()"
                    class="flex h-11 w-full cursor-pointer items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800"
                    data-test="welcome-register-link"
                >
                    {{ t('auth.createAccount') }}
                </Link>
            </section>

            <p class="mt-5 text-center text-xs text-slate-400">
                © {{ new Date().getFullYear() }} TOR2Build
            </p>
        </div>
    </main>
</template>

<style scoped>
.welcome-light {
    color-scheme: light;
    --background: hsl(0 0% 100%);
    --foreground: hsl(0 0% 3.9%);
    --card: hsl(0 0% 100%);
    --card-foreground: hsl(0 0% 3.9%);
    --popover: hsl(0 0% 100%);
    --popover-foreground: hsl(0 0% 3.9%);
    --primary: hsl(160 84% 30%);
    --primary-foreground: hsl(0 0% 98%);
    --secondary: hsl(0 0% 92.1%);
    --secondary-foreground: hsl(0 0% 9%);
    --muted: hsl(0 0% 96.1%);
    --muted-foreground: hsl(0 0% 45.1%);
    --accent: hsl(0 0% 96.1%);
    --accent-foreground: hsl(0 0% 9%);
    --border: hsl(158 30% 88%);
    --input: hsl(158 32% 78%);
    --ring: hsl(160 84% 30%);
}

.welcome-light :deep(input:not([type='checkbox'])) {
    background-color: white;
    border-color: hsl(158 32% 78%);
}

.welcome-light :deep(input:not([type='checkbox']):focus) {
    border-color: #059669;
}
</style>
