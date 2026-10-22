<script setup lang="ts">
import { computed } from 'vue';
import './tokens.css';
import type { CompactSidebarGroup, CompactSidebarLanguage } from './types';

const props = withDefaults(
    defineProps<{
        brandName: string;
        language: CompactSidebarLanguage;
        groups: CompactSidebarGroup[];
        expanded?: boolean;
        drawerOpen?: boolean;
    }>(),
    { expanded: false, drawerOpen: false },
);

const emit = defineEmits<{
    'update:expanded': [value: boolean];
    'update:drawerOpen': [value: boolean];
}>();

const copy = computed(() =>
    props.language === 'km'
        ? {
              navigation: 'ម៉ឺនុយគ្រប់គ្រង',
              expand: 'ពង្រីកម៉ឺនុយ',
              compact: 'បង្រួមម៉ឺនុយ',
              open: 'បើកម៉ឺនុយ',
              close: 'បិទម៉ឺនុយ',
              skip: 'រំលងទៅមាតិកា',
          }
        : {
              navigation: 'Administration navigation',
              expand: 'Expand navigation',
              compact: 'Use compact navigation',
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
        class="compact-sidebar-shell"
        :class="{ 'is-expanded': expanded, 'is-drawer-open': drawerOpen }"
        :lang="language"
    >
        <a class="skip-link" href="#compact-sidebar-content">{{ copy.skip }}</a>
        <button
            v-if="drawerOpen"
            class="drawer-scrim"
            type="button"
            :aria-label="copy.close"
            @click="closeDrawer"
        />

        <aside
            id="compact-sidebar-navigation"
            class="sidebar"
            :aria-label="copy.navigation"
        >
            <div class="brand-row">
                <slot name="brand">
                    <span class="brand-mark" aria-hidden="true">C</span>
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
                    aria-controls="compact-sidebar-navigation"
                    @click="emit('update:drawerOpen', true)"
                >
                    <span aria-hidden="true">☰</span>
                </button>
                <slot name="topbar" />
            </header>
            <main id="compact-sidebar-content" class="content" tabindex="-1">
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
.compact-sidebar-shell {
    display: grid;
    min-height: 100vh;
    grid-template-columns: var(--cs-size-sidebar-compact) minmax(0, 1fr);
    background: var(--cs-color-canvas);
    color: var(--cs-color-text);
    font-family: 'Noto Sans Khmer', Inter, system-ui, sans-serif;
}
.compact-sidebar-shell.is-expanded {
    grid-template-columns: var(--cs-size-sidebar-expanded) minmax(0, 1fr);
}
.skip-link {
    position: fixed;
    z-index: 60;
    top: 0.5rem;
    left: -9999px;
    border-radius: var(--cs-radius-control);
    background: var(--cs-color-surface);
    color: var(--cs-color-text);
    padding: var(--cs-space-control);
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
    border-inline-end: 1px solid var(--cs-color-border);
    background: var(--cs-color-surface);
    transition: width 160ms ease;
}
.brand-row,
.topbar {
    display: flex;
    min-height: var(--cs-size-topbar);
    align-items: center;
    gap: var(--cs-space-control);
    border-bottom: 1px solid var(--cs-color-border);
    padding: var(--cs-space-control);
}
.brand-mark,
.destination-icon {
    display: grid;
    width: 2.25rem;
    height: 2.25rem;
    flex: 0 0 2.25rem;
    place-items: center;
    border-radius: var(--cs-radius-control);
}
.brand-mark,
.fallback {
    background: var(--cs-color-brand);
    color: white;
    font-weight: 800;
}
.navigation {
    flex: 1;
    overflow-y: auto;
    padding: 0.75rem var(--cs-space-control);
}
.group-label {
    margin: 0.75rem 0.5rem 0.35rem;
    color: var(--cs-color-text-muted);
    font-size: 0.7rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.destination {
    display: flex;
    min-height: 3rem;
    align-items: center;
    gap: 0.65rem;
    border-radius: var(--cs-radius-control);
    color: var(--cs-color-text-muted);
    padding: 0.375rem;
    text-decoration: none;
}
.destination:hover,
.destination.is-active {
    background: var(--cs-color-brand-soft);
    color: var(--cs-color-brand-strong);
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
    border: 1px solid var(--cs-color-border);
    border-radius: var(--cs-radius-control);
    background: var(--cs-color-surface);
    color: var(--cs-color-text);
    cursor: pointer;
}
.desktop-expand {
    margin: var(--cs-space-control);
}
.sidebar-footer {
    border-top: 1px solid var(--cs-color-border);
    padding: var(--cs-space-control);
}
.workspace {
    min-width: 0;
}
.topbar {
    position: sticky;
    z-index: 20;
    top: 0;
    justify-content: space-between;
    background: var(--cs-color-surface);
}
.content {
    width: min(100%, var(--cs-size-content-max));
    margin-inline: auto;
    padding: var(--cs-space-page);
}
button:focus-visible,
a:focus-visible {
    outline: 3px solid var(--cs-color-focus);
    outline-offset: 2px;
}
.drawer-trigger,
.drawer-close,
.drawer-scrim {
    display: none;
}
.compact-sidebar-shell:not(.is-expanded) .expanded-label,
.compact-sidebar-shell:not(.is-expanded) .group-label,
.compact-sidebar-shell:not(.is-expanded) .destination-badge {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
@media (max-width: 47.99rem) {
    .compact-sidebar-shell,
    .compact-sidebar-shell.is-expanded {
        grid-template-columns: minmax(0, 1fr);
    }
    .sidebar {
        position: fixed;
        inset: 0 auto 0 0;
        width: min(var(--cs-size-sidebar-expanded), calc(100vw - 3rem));
        transform: translateX(-105%);
        transition: transform 160ms ease;
        box-shadow: var(--cs-shadow-floating);
    }
    .is-drawer-open .sidebar {
        transform: translateX(0);
    }
    .compact-sidebar-shell .expanded-label,
    .compact-sidebar-shell .group-label,
    .compact-sidebar-shell .destination-badge {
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
