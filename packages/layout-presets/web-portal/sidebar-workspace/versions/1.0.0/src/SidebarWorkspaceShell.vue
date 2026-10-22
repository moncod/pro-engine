<script setup lang="ts">
import { computed } from 'vue';
import './tokens.css';
import type { SidebarWorkspaceGroup, SidebarWorkspaceLanguage } from './types';

const props = withDefaults(
    defineProps<{
        brandName: string;
        language: SidebarWorkspaceLanguage;
        groups: SidebarWorkspaceGroup[];
        expanded?: boolean;
        drawerOpen?: boolean;
    }>(),
    { expanded: true, drawerOpen: false },
);

const emit = defineEmits<{
    'update:expanded': [value: boolean];
    'update:drawerOpen': [value: boolean];
}>();

const copy = computed(() =>
    props.language === 'km'
        ? {
              navigation: 'ម៉ឺនុយកន្លែងធ្វើការ',
              expand: 'ពង្រីកម៉ឺនុយ',
              compact: 'បង្រួមម៉ឺនុយ',
              open: 'បើកម៉ឺនុយ',
              close: 'បិទម៉ឺនុយ',
              skip: 'រំលងទៅមាតិកា',
          }
        : {
              navigation: 'Workspace navigation',
              expand: 'Expand navigation',
              compact: 'Use collapsed navigation',
              open: 'Open navigation',
              close: 'Close navigation',
              skip: 'Skip to content',
          },
);

const visibleGroups = computed(() =>
    props.groups
        .map((group) => ({
            ...group,
            destinations: group.destinations.filter(
                (destination) => destination.visible !== false,
            ),
        }))
        .filter((group) => group.destinations.length > 0),
);

function closeDrawer(): void {
    emit('update:drawerOpen', false);
}
</script>

<template>
    <div
        class="sidebar-workspace-shell"
        :class="{ 'is-expanded': expanded, 'is-drawer-open': drawerOpen }"
        :lang="language"
    >
        <a class="skip-link" href="#sidebar-workspace-content">{{
            copy.skip
        }}</a>
        <button
            v-if="drawerOpen"
            class="drawer-scrim"
            type="button"
            :aria-label="copy.close"
            @click="closeDrawer"
        />

        <aside
            id="sidebar-workspace-navigation"
            class="sidebar"
            :aria-label="copy.navigation"
        >
            <div class="brand-row">
                <slot name="brand">
                    <span class="brand-mark" aria-hidden="true">W</span>
                    <strong class="expanded-label">{{ brandName }}</strong>
                </slot>
                <button
                    class="drawer-close"
                    type="button"
                    :aria-label="copy.close"
                    @click="closeDrawer"
                >
                    <span aria-hidden="true">×</span>
                </button>
            </div>

            <nav class="navigation">
                <section v-for="group in visibleGroups" :key="group.id">
                    <h2 class="group-label">{{ group.label[language] }}</h2>
                    <a
                        v-for="destination in group.destinations"
                        :key="destination.id"
                        class="destination"
                        :class="{ 'is-active': destination.active }"
                        :href="destination.href"
                        :aria-current="destination.active ? 'page' : undefined"
                        :aria-label="destination.label[language]"
                        :title="
                            !expanded ? destination.label[language] : undefined
                        "
                        @click="closeDrawer"
                    >
                        <component
                            :is="destination.icon"
                            v-if="destination.icon"
                            class="destination-icon"
                            aria-hidden="true"
                        />
                        <span
                            v-else
                            class="destination-icon fallback"
                            aria-hidden="true"
                        >
                            {{ destination.label[language].slice(0, 1) }}
                        </span>
                        <span class="expanded-label">{{
                            destination.label[language]
                        }}</span>
                        <span
                            v-if="destination.badge"
                            class="destination-badge"
                        >
                            {{ destination.badge }}
                        </span>
                    </a>
                </section>
            </nav>

            <button
                class="desktop-expand"
                type="button"
                :aria-label="expanded ? copy.compact : copy.expand"
                :aria-expanded="expanded"
                @click="emit('update:expanded', !expanded)"
            >
                <span aria-hidden="true">{{ expanded ? '‹' : '›' }}</span>
                <span class="expanded-label">{{
                    expanded ? copy.compact : copy.expand
                }}</span>
            </button>
            <div v-if="$slots.footer" class="sidebar-footer">
                <slot name="footer" />
            </div>
        </aside>

        <div class="workspace">
            <header class="topbar">
                <button
                    class="drawer-trigger"
                    type="button"
                    :aria-label="copy.open"
                    :aria-expanded="drawerOpen"
                    aria-controls="sidebar-workspace-navigation"
                    @click="emit('update:drawerOpen', true)"
                >
                    <span aria-hidden="true">☰</span>
                </button>
                <slot name="topbar" />
            </header>
            <main id="sidebar-workspace-content" class="content" tabindex="-1">
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
.sidebar-workspace-shell {
    display: grid;
    min-height: 100vh;
    grid-template-columns: var(--sw-size-sidebar-compact) minmax(0, 1fr);
    background: var(--sw-color-canvas);
    color: var(--sw-color-text);
    font-family: 'Noto Sans Khmer', Inter, system-ui, sans-serif;
}
.sidebar-workspace-shell.is-expanded {
    grid-template-columns: var(--sw-size-sidebar-expanded) minmax(0, 1fr);
}
.skip-link {
    position: fixed;
    z-index: 60;
    top: 0.5rem;
    left: -9999px;
    border-radius: var(--sw-radius-control);
    background: var(--sw-color-surface);
    color: var(--sw-color-text);
    padding: var(--sw-space-control);
}
.skip-link:focus {
    left: 0.5rem;
}
.sidebar {
    position: sticky;
    z-index: 30;
    top: 0;
    display: flex;
    height: 100vh;
    min-width: 0;
    flex-direction: column;
    overflow: hidden;
    border-inline-end: 1px solid var(--sw-color-border);
    background: var(--sw-color-surface);
    transition: width 160ms ease;
}
.brand-row,
.topbar {
    display: flex;
    min-height: var(--sw-size-topbar);
    align-items: center;
    gap: var(--sw-space-control);
    border-bottom: 1px solid var(--sw-color-border);
    padding: var(--sw-space-control);
}
.brand-mark,
.destination-icon {
    display: grid;
    width: 2.25rem;
    height: 2.25rem;
    flex: 0 0 2.25rem;
    place-items: center;
    border-radius: var(--sw-radius-control);
}
.brand-mark,
.fallback {
    background: var(--sw-color-brand);
    color: white;
    font-weight: 800;
}
.navigation {
    flex: 1;
    overflow-y: auto;
    padding: 0.75rem var(--sw-space-control);
}
.group-label {
    margin: 0.75rem 0.5rem 0.35rem;
    color: var(--sw-color-text-muted);
    font-size: 0.7rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.destination {
    display: flex;
    min-height: 3rem;
    align-items: center;
    gap: 0.65rem;
    border-radius: var(--sw-radius-control);
    color: var(--sw-color-text-muted);
    padding: 0.375rem;
    text-decoration: none;
}
.destination:hover,
.destination.is-active {
    background: var(--sw-color-brand-soft);
    color: var(--sw-color-brand-strong);
}
.destination-badge {
    margin-inline-start: auto;
    font-size: 0.75rem;
}
.desktop-expand,
button {
    display: inline-flex;
    min-width: 2.5rem;
    min-height: 2.5rem;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border: 1px solid var(--sw-color-border);
    border-radius: var(--sw-radius-control);
    background: var(--sw-color-surface);
    color: var(--sw-color-text);
    cursor: pointer;
}
.desktop-expand {
    margin: var(--sw-space-control);
}
.sidebar-footer {
    border-top: 1px solid var(--sw-color-border);
    padding: var(--sw-space-control);
}
.workspace {
    min-width: 0;
}
.topbar {
    position: sticky;
    z-index: 20;
    top: 0;
    justify-content: space-between;
    background: var(--sw-color-surface);
}
.content {
    width: min(100%, var(--sw-size-content-max));
    margin-inline: auto;
    padding: var(--sw-space-page);
}
button:focus-visible,
a:focus-visible {
    outline: 3px solid var(--sw-color-focus);
    outline-offset: 2px;
}
.drawer-trigger,
.drawer-close,
.drawer-scrim {
    display: none;
}
.sidebar-workspace-shell:not(.is-expanded) .expanded-label,
.sidebar-workspace-shell:not(.is-expanded) .group-label,
.sidebar-workspace-shell:not(.is-expanded) .destination-badge {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
@media (max-width: 47.99rem) {
    .sidebar-workspace-shell,
    .sidebar-workspace-shell.is-expanded {
        grid-template-columns: minmax(0, 1fr);
    }
    .sidebar {
        position: fixed;
        inset: 0 auto 0 0;
        width: min(var(--sw-size-sidebar-expanded), calc(100vw - 3rem));
        transform: translateX(-105%);
        transition: transform 160ms ease;
        box-shadow: var(--sw-shadow-floating);
    }
    .is-drawer-open .sidebar {
        transform: translateX(0);
    }
    .sidebar-workspace-shell .expanded-label,
    .sidebar-workspace-shell .group-label,
    .sidebar-workspace-shell .destination-badge {
        position: static;
        width: auto;
        height: auto;
        overflow: visible;
        clip: auto;
        white-space: normal;
    }
    .drawer-trigger,
    .drawer-close {
        display: inline-flex;
    }
    .drawer-close {
        margin-inline-start: auto;
    }
    .desktop-expand {
        display: none;
    }
    .drawer-scrim {
        position: fixed;
        z-index: 25;
        inset: 0;
        display: block;
        border: 0;
        border-radius: 0;
        background: rgb(15 23 42 / 45%);
    }
}
@media (prefers-reduced-motion: reduce) {
    .sidebar {
        transition: none;
    }
}
</style>
