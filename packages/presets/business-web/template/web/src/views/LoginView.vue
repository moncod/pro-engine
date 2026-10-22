<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
const email = ref(''),
    password = ref(''),
    error = ref(''),
    loading = ref(false),
    router = useRouter();
async function login() {
    loading.value = true;
    error.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const response = await fetch('/api/login', {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({
                email: email.value,
                password: password.value,
            }),
        });
        if (!response.ok)
            throw new Error(
                (await response.json()).message ?? 'Sign in failed',
            );
        await router.push('/assets');
    } catch (value) {
        error.value = value instanceof Error ? value.message : 'Sign in failed';
    } finally {
        loading.value = false;
    }
}
</script>
<template>
    <main>
        <div class="page-heading">
            <div>
                <p class="eyebrow">Welcome back</p>
                <h1>Sign in / ចូលប្រើ</h1>
                <p class="lede">Use your team account to continue.</p>
            </div>
        </div>
        <form class="card form-card" @submit.prevent="login">
            <div class="field">
                <label for="email">Email</label
                ><input
                    id="email"
                    v-model="email"
                    type="email"
                    autocomplete="username"
                    required
                />
            </div>
            <div class="field">
                <label for="password">Password</label
                ><input
                    id="password"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    required
                />
            </div>
            <button :disabled="loading">
                {{ loading ? 'Signing in…' : 'Sign in' }}
            </button>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
        </form>
    </main>
</template>
