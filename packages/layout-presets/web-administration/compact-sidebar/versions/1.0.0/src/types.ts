import type { Component } from 'vue';

export type CompactSidebarLanguage = 'en' | 'km';

export interface CompactSidebarDestination {
    id: string;
    label: Record<CompactSidebarLanguage, string>;
    href: string;
    icon?: Component;
    active?: boolean;
    badge?: string;
    visible?: boolean;
}

export interface CompactSidebarGroup {
    id: string;
    label: Record<CompactSidebarLanguage, string>;
    destinations: CompactSidebarDestination[];
}
