<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
    }>(),
    { title: '', description: '' },
);
const { t } = useLocale();
const localizedTitle = computed(() => {
    if (props.title === 'Log in to your account') return t('auth.loginTitle');
    if (props.title === 'Create an account') return t('auth.registerTitle');
    if (props.title === 'Forgot password') return t('auth.forgotTitle');
    if (props.title === 'Reset password') return t('auth.resetTitle');
    if (props.title === 'Email verification') return t('auth.verifyTitle');
    if (props.title === 'Confirm password') return t('auth.confirmTitle');
    return props.title;
});
const localizedDescription = computed(() => {
    if (props.description === 'Enter your email and password below to log in')
        return t('auth.loginDescription');
    if (props.description === 'Enter your details below to create your account')
        return t('auth.registerDescription');
    if (
        props.description ===
        'Enter your email to receive a password reset link'
    )
        return t('auth.forgotDescription');
    if (props.description === 'Please enter your new password below')
        return t('auth.resetDescription');
    if (
        props.description ===
        'Please verify your email address by clicking on the link we just emailed to you.'
    )
        return t('auth.verifyDescription');
    if (
        props.description ===
        'This is a secure area of the application. Please confirm your password before continuing.'
    )
        return t('auth.confirmDescription');
    return props.description;
});
</script>

<template>
    <AuthLayout :title="localizedTitle" :description="localizedDescription">
        <slot />
    </AuthLayout>
</template>
