import { createInertiaApp } from '@inertiajs/vue3';
import {
    initializeTheme,
    updateTheme,
    type Appearance,
} from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { createWorkspaceRouter } from '@/router';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

function applyPageAppearance(name: string): void {
    if (typeof window === 'undefined') return;

    if (name === 'Welcome' || name.startsWith('auth/')) {
        document.documentElement.classList.remove('dark');
        return;
    }

    updateTheme(
        (window.localStorage.getItem('appearance') as Appearance | null) ??
            'system',
    );
}

initializeTheme();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        applyPageAppearance(name);
        switch (true) {
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.use(createWorkspaceRouter());
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will listen for flash toast data from the server...
initializeFlashToast();
