<script setup lang="ts">
import { computed } from 'vue';
import './tokens.css';
import type { BusinessSidebarGroup, BusinessSidebarLanguage } from './types';

const props = withDefaults(
    defineProps<{
        brandName: string;
        language: BusinessSidebarLanguage;
        groups: BusinessSidebarGroup[];
        collapsed?: boolean;
        drawerOpen?: boolean;
    }>(),
    { collapsed: false, drawerOpen: false },
);

const emit = defineEmits<{
    'update:collapsed': [value: boolean];
    'update:drawerOpen': [value: boolean];
}>();

const copy = computed(() =>
    props.language === 'km'
        ? {
              navigation: 'ម៉ឺនុយមេ',
              collapse: 'បង្រួមម៉ឺនុយ',
              expand: 'ពង្រីកម៉ឺនុយ',
              open: 'បើកម៉ឺនុយ',
              close: 'បិទម៉ឺនុយ',
              skip: 'រំលងទៅមាតិកា',
          }
        : {
              navigation: 'Primary navigation',
              collapse: 'Collapse navigation',
              expand: 'Expand navigation',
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
        class="business-sidebar-shell"
        :class="{ 'is-collapsed': collapsed, 'is-drawer-open': drawerOpen }"
        :lang="language"
    >
        <a class="skip-link" href="#business-sidebar-content">{{
            copy.skip
        }}</a>
        <button
            v-if="drawerOpen"
            class="drawer-scrim"
            type="button"
            :aria-label="copy.close"
            @click="closeDrawer"
        />

        <aside class="sidebar" :aria-label="copy.navigation">
            <div class="brand-row">
                <slot name="brand">
                    <span class="brand-mark" aria-hidden="true">B</span>
                    <strong class="collapsible-label">{{ brandName }}</strong>
                </slot>
                <button
                    class="desktop-collapse"
                    type="button"
                    :aria-label="collapsed ? copy.expand : copy.collapse"
                    :aria-expanded="!collapsed"
                    @click="emit('update:collapsed', !collapsed)"
                >
                    <span aria-hidden="true">{{ collapsed ? '›' : '‹' }}</span>
                </button>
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
                        :title="
                            collapsed ? destination.label[language] : undefined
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
                            class="destination-fallback"
                            aria-hidden="true"
                        >
                            {{ destination.label[language].slice(0, 1) }}
                        </span>
                        <span class="collapsible-label">{{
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
                    @click="emit('update:drawerOpen', true)"
                >
                    <span aria-hidden="true">☰</span>
                </button>
                <slot name="topbar" />
            </header>
            <main id="business-sidebar-content" class="content" tabindex="-1">
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
.business-sidebar-shell {
    display: grid;
    min-height: 100vh;
    grid-template-columns: var(--bs-size-sidebar-expanded) minmax(0, 1fr);
    background: var(--bs-color-canvas);
    color: var(--bs-color-text);
    font-family: 'Noto Sans Khmer', Inter, system-ui, sans-serif;
}
.business-sidebar-shell.is-collapsed {
    grid-template-columns: var(--bs-size-sidebar-collapsed) minmax(0, 1fr);
}
.skip-link {
    position: fixed;
    z-index: 60;
    top: 0.5rem;
    left: -9999px;
    border-radius: var(--bs-radius-control);
    background: var(--bs-color-surface);
    color: var(--bs-color-text);
    padding: var(--bs-space-control);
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
    border-inline-end: 1px solid var(--bs-color-border);
    background: var(--bs-color-surface);
}
.brand-row,
.topbar {
    display: flex;
    min-height: var(--bs-size-topbar);
    align-items: center;
    gap: var(--bs-space-control);
    border-bottom: 1px solid var(--bs-color-border);
    padding: var(--bs-space-control) var(--bs-space-panel);
}
.brand-mark,
.destination-fallback {
    display: grid;
    flex: 0 0 2rem;
    place-items: center;
    border-radius: var(--bs-radius-control);
    background: var(--bs-color-brand);
    color: white;
    font-weight: 800;
}
.brand-mark {
    width: 2rem;
    height: 2rem;
}
.navigation {
    flex: 1;
    overflow-y: auto;
    padding: var(--bs-space-panel) var(--bs-space-control);
}
.group-label {
    margin: 0.85rem var(--bs-space-control) 0.35rem;
    color: var(--bs-color-text-muted);
    font-size: 0.7rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}
.destination {
    display: flex;
    min-height: 2.75rem;
    align-items: center;
    gap: var(--bs-space-control);
    border-radius: var(--bs-radius-control);
    color: var(--bs-color-text-muted);
    padding: 0.5rem var(--bs-space-control);
    text-decoration: none;
}
.destination:hover,
.destination.is-active {
    background: var(--bs-color-brand-soft);
    color: var(--bs-color-brand-strong);
}
.destination-icon,
.destination-fallback {
    width: 1.5rem;
    height: 1.5rem;
    flex: 0 0 1.5rem;
}
.destination-badge {
    margin-inline-start: auto;
    border-radius: 999px;
    background: var(--bs-color-surface-muted);
    padding: 0.1rem 0.45rem;
    font-size: 0.7rem;
}
.sidebar-footer {
    border-top: 1px solid var(--bs-color-border);
    padding: var(--bs-space-panel);
}
.workspace {
    min-width: 0;
}
.topbar {
    position: sticky;
    z-index: 20;
    top: 0;
    justify-content: space-between;
    background: color-mix(in srgb, var(--bs-color-surface) 92%, transparent);
    backdrop-filter: blur(12px);
}
.content {
    width: min(100%, var(--bs-size-content-max));
    margin-inline: auto;
    padding: var(--bs-space-page);
}
button {
    display: inline-grid;
    min-width: 2.25rem;
    min-height: 2.25rem;
    place-items: center;
    border: 1px solid var(--bs-color-border);
    border-radius: var(--bs-radius-control);
    background: var(--bs-color-surface);
    color: var(--bs-color-text);
    cursor: pointer;
}
button:focus-visible,
a:focus-visible {
    outline: 3px solid var(--bs-color-focus);
    outline-offset: 2px;
}
.drawer-trigger,
.drawer-close,
.drawer-scrim {
    display: none;
}
.is-collapsed .collapsible-label,
.is-collapsed .group-label,
.is-collapsed .destination-badge {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
.is-collapsed .destination {
    justify-content: center;
}
@media (max-width: 47.99rem) {
    .business-sidebar-shell,
    .business-sidebar-shell.is-collapsed {
        grid-template-columns: minmax(0, 1fr);
    }
    .sidebar {
        position: fixed;
        inset: 0 auto 0 0;
        width: min(20rem, calc(100vw - 3rem));
        transform: translateX(-105%);
        transition: transform 180ms ease;
    }
    [dir='rtl'] .sidebar {
        inset: 0 0 0 auto;
        transform: translateX(105%);
    }
    .is-drawer-open .sidebar {
        transform: translateX(0);
    }
    .drawer-trigger,
    .drawer-close {
        display: inline-grid;
    }
    .desktop-collapse {
        display: none;
    }
    .drawer-close {
        margin-inline-start: auto;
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
