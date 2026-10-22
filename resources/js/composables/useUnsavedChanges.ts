import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, type Ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';

export function useUnsavedChanges(
    dirty: Readonly<Ref<boolean>>,
    message: () => string,
): { confirmDiscard: () => boolean } {
    const confirmDiscard = (): boolean =>
        !dirty.value ||
        typeof window === 'undefined' ||
        window.confirm(message());

    const beforeUnload = (event: BeforeUnloadEvent): void => {
        if (!dirty.value) return;
        event.preventDefault();
        event.returnValue = '';
    };

    let stopInertiaListener: (() => void) | undefined;

    onBeforeRouteLeave(() => confirmDiscard());
    onMounted(() => {
        window.addEventListener('beforeunload', beforeUnload);
        stopInertiaListener = router.on('before', () => confirmDiscard());
    });
    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', beforeUnload);
        stopInertiaListener?.();
    });

    return { confirmDiscard };
}
