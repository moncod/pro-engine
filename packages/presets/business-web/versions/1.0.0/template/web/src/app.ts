import { createInertiaApp } from '@inertiajs/vue3';
import axios from 'axios';
import { createPinia } from 'pinia';
import { createApp, h, type DefineComponent } from 'vue';
import { createI18n } from 'vue-i18n';
import './styles.css';
import { messages } from './i18n/messages';

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.withCredentials = true;
axios.defaults.withXSRFToken = true;

const pages = import.meta.glob<{ default: DefineComponent }>(
    './pages/**/*.vue',
);

void createInertiaApp({
    title: (title) =>
        title ? `${title} · {{PROJECT_NAME}}` : '{{PROJECT_NAME}}',
    resolve: async (name) => {
        const page = pages[`./pages/${name}.vue`];
        if (!page) throw new Error(`Unknown Inertia page: ${name}`);
        return (await page()).default;
    },
    setup({ el, App, props, plugin }) {
        const locale = props.initialPage.props.locale === 'km' ? 'km' : 'en';
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(createPinia())
            .use(
                createI18n({
                    legacy: false,
                    locale,
                    fallbackLocale: 'en',
                    messages,
                }),
            )
            .mount(el);
    },
    progress: { color: '#087f5b', showSpinner: true },
});
