import type { Component } from 'vue';

export type TopNavigationLanguage = 'en' | 'km';

export interface TopNavigationDestination {
    id: string;
    label: Record<TopNavigationLanguage, string>;
    href: string;
    icon?: Component;
    active?: boolean;
    visible?: boolean;
}
