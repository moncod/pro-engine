import type { Component } from 'vue';

export type SidebarWorkspaceLanguage = 'en' | 'km';

export interface SidebarWorkspaceDestination {
    id: string;
    label: Record<SidebarWorkspaceLanguage, string>;
    href: string;
    icon?: Component;
    active?: boolean;
    badge?: string;
    visible?: boolean;
}

export interface SidebarWorkspaceGroup {
    id: string;
    label: Record<SidebarWorkspaceLanguage, string>;
    destinations: SidebarWorkspaceDestination[];
}
