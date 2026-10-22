<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { useLocale } from '@/composables/useLocale';
import type { MessageKey } from '@/i18n/messages';

type Props = {
    breadcrumbs: BreadcrumbItemType[];
};

defineProps<Props>();
const { t } = useLocale();
const knownTitles: Record<string, MessageKey> = {
    Projects: 'nav.projects',
    Dashboard: 'nav.dashboard',
    Settings: 'nav.settings',
};
function title(value: string): string {
    const key = knownTitles[value];
    return key ? t(key) : value;
}
</script>

<template>
    <Breadcrumb>
        <BreadcrumbList>
            <template v-for="(item, index) in breadcrumbs" :key="index">
                <BreadcrumbItem>
                    <template v-if="index === breadcrumbs.length - 1">
                        <BreadcrumbPage>{{ title(item.title) }}</BreadcrumbPage>
                    </template>
                    <template v-else>
                        <BreadcrumbLink as-child>
                            <Link :href="item.href">{{
                                title(item.title)
                            }}</Link>
                        </BreadcrumbLink>
                    </template>
                </BreadcrumbItem>
                <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
            </template>
        </BreadcrumbList>
    </Breadcrumb>
</template>
