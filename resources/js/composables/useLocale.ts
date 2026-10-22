import { onMounted, readonly, ref } from 'vue';
import { type Locale, type MessageKey, translate } from '@/i18n/messages';

const STORAGE_KEY = 'tor2build.locale';
const locale = ref<Locale>('en');
let initialized = false;

function isLocale(value: string | null): value is Locale {
    return value === 'en' || value === 'km';
}

function applyLocale(value: Locale): void {
    locale.value = value;
    if (typeof document !== 'undefined') {
        document.documentElement.lang = value;
    }
}

export function useLocale() {
    onMounted(() => {
        if (!initialized) {
            initialized = true;
            const stored = window.localStorage.getItem(STORAGE_KEY);
            applyLocale(isLocale(stored) ? stored : 'en');
        }
    });

    function setLocale(value: Locale): void {
        applyLocale(value);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(STORAGE_KEY, value);
        }
    }

    return {
        locale: readonly(locale),
        setLocale,
        t: (key: MessageKey): string => translate(locale.value, key),
    };
}
