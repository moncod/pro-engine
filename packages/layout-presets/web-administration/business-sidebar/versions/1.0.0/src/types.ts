import type { Component } from 'vue';

export type BusinessSidebarLanguage = 'en' | 'km';

export interface BusinessSidebarDestination {
    id: string;
    label: Record<BusinessSidebarLanguage, string>;
    href: string;
    icon?: Component;
    active?: boolean;
    badge?: string;
    visible?: boolean;
}

export interface BusinessSidebarGroup {
    id: string;
    label: Record<BusinessSidebarLanguage, string>;
    destinations: BusinessSidebarDestination[];
}
