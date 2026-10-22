<script setup lang="ts">
import { computed } from 'vue';
import './tokens.css';
import type { TopNavigationDestination, TopNavigationLanguage } from './types';

const props = withDefaults(
    defineProps<{
        brandName: string;
        language: TopNavigationLanguage;
        destinations: TopNavigationDestination[];
        menuOpen?: boolean;
    }>(),
    { menuOpen: false },
);

const emit = defineEmits<{
    'update:menuOpen': [value: boolean];
}>();

const copy = computed(() =>
    props.language === 'km'
        ? {
              navigation: 'ម៉ឺនុយមេ',
              open: 'បើកម៉ឺនុយ',
              close: 'បិទម៉ឺនុយ',
              skip: 'រំលងទៅមាតិកា',
          }
        : {
              navigation: 'Primary navigation',
              open: 'Open navigation',
              close: 'Close navigation',
              skip: 'Skip to content',
          },
);

const visibleDestinations = computed(() =>
    props.destinations.filter((destination) => destination.visible !== false),
);

function closeMenu(): void {
    emit('update:menuOpen', false);
}
</script>

<template>
    <div
        class="top-navigation-shell"
        :class="{ 'is-menu-open': menuOpen }"
        :lang="language"
    >
        <a class="skip-link" href="#top-navigation-content">{{ copy.skip }}</a>

        <header class="site-header">
            <div class="header-inner">
                <slot name="brand">
                    <a class="brand" href="/">
                        <span class="brand-mark" aria-hidden="true">T</span>
                        <strong>{{ brandName }}</strong>
                    </a>
                </slot>

                <button
                    class="menu-trigger"
                    type="button"
                    :aria-label="menuOpen ? copy.close : copy.open"
                    :aria-expanded="menuOpen"
                    aria-controls="top-navigation-menu"
                    @click="emit('update:menuOpen', !menuOpen)"
                >
                    <span aria-hidden="true">{{ menuOpen ? '×' : '☰' }}</span>
                </button>

                <nav
                    id="top-navigation-menu"
                    class="navigation"
                    :aria-label="copy.navigation"
                >
                    <a
                        v-for="destination in visibleDestinations"
                        :key="destination.id"
                        class="destination"
                        :class="{ 'is-active': destination.active }"
                        :href="destination.href"
                        :aria-current="destination.active ? 'page' : undefined"
                        @click="closeMenu"
                    >
                        <component
                            :is="destination.icon"
                            v-if="destination.icon"
                            class="destination-icon"
                            aria-hidden="true"
                        />
                        <span>{{ destination.label[language] }}</span>
                    </a>
                </nav>

                <div v-if="$slots.actions" class="header-actions">
                    <slot name="actions" />
                </div>
            </div>
        </header>

        <button
            v-if="menuOpen"
            class="menu-scrim"
            type="button"
            :aria-label="copy.close"
            @click="closeMenu"
        />

        <main id="top-navigation-content" class="content" tabindex="-1">
            <slot />
        </main>
    </div>
</template>

<style scoped>
.top-navigation-shell {
    min-height: 100vh;
    overflow-x: clip;
    background: var(--tn-color-canvas);
    color: var(--tn-color-text);
    font-family: 'Noto Sans Khmer', Inter, system-ui, sans-serif;
}
.skip-link {
    position: fixed;
    z-index: 60;
    top: 0.5rem;
    left: -9999px;
    border-radius: var(--tn-radius-control);
    background: var(--tn-color-surface);
    color: var(--tn-color-text);
    padding: var(--tn-space-control);
}
.skip-link:focus {
    left: 0.5rem;
}
.site-header {
    position: sticky;
    z-index: 30;
    top: 0;
    border-bottom: 1px solid var(--tn-color-border);
    background: color-mix(in srgb, var(--tn-color-surface) 94%, transparent);
    backdrop-filter: blur(12px);
}
.header-inner {
    display: flex;
    width: min(100%, var(--tn-size-content-max));
    min-height: var(--tn-size-header);
    margin-inline: auto;
    align-items: center;
    gap: var(--tn-space-header);
    padding-inline: var(--tn-space-page);
}
.brand,
.destination {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
}
.brand {
    flex: 0 0 auto;
    gap: var(--tn-space-control);
    color: var(--tn-color-text);
}
.brand-mark {
    display: grid;
    width: 2rem;
    height: 2rem;
    place-items: center;
    border-radius: var(--tn-radius-control);
    background: var(--tn-color-brand);
    color: white;
    font-weight: 800;
}
.navigation {
    display: flex;
    min-width: 0;
    flex: 1;
    align-items: center;
    gap: 0.25rem;
}
.destination {
    min-height: 2.75rem;
    gap: 0.5rem;
    border-radius: var(--tn-radius-control);
    color: var(--tn-color-text-muted);
    padding: 0.5rem var(--tn-space-control);
    white-space: nowrap;
}
.destination:hover,
.destination.is-active {
    background: var(--tn-color-brand-soft);
    color: var(--tn-color-brand-strong);
}
.destination-icon {
    width: 1.25rem;
    height: 1.25rem;
    flex: 0 0 1.25rem;
}
.header-actions {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: var(--tn-space-control);
}
.menu-trigger,
.menu-scrim {
    display: none;
}
.menu-trigger {
    min-width: 2.75rem;
    min-height: 2.75rem;
    place-items: center;
    border: 1px solid var(--tn-color-border);
    border-radius: var(--tn-radius-control);
    background: var(--tn-color-surface);
    color: var(--tn-color-text);
    cursor: pointer;
}
.content {
    width: min(100%, var(--tn-size-content-max));
    margin-inline: auto;
    padding: var(--tn-space-page);
}
button:focus-visible,
a:focus-visible {
    outline: 3px solid var(--tn-color-focus);
    outline-offset: 2px;
}
@media (max-width: 63.99rem) {
    .header-inner {
        flex-wrap: wrap;
    }
    .menu-trigger {
        display: inline-grid;
        margin-inline-start: auto;
    }
    .navigation {
        position: fixed;
        z-index: 40;
        top: var(--tn-size-header);
        right: 0;
        bottom: 0;
        display: flex;
        width: min(var(--tn-size-drawer), calc(100vw - 3rem));
        flex-direction: column;
        align-items: stretch;
        overflow-y: auto;
        border-inline-start: 1px solid var(--tn-color-border);
        background: var(--tn-color-surface);
        padding: var(--tn-space-header);
        box-shadow: var(--tn-shadow-raised);
        transform: translateX(105%);
        transition: transform 180ms ease;
    }
    [dir='rtl'] .navigation {
        right: auto;
        left: 0;
        transform: translateX(-105%);
    }
    .is-menu-open .navigation {
        transform: translateX(0);
    }
    .destination {
        width: 100%;
        white-space: normal;
    }
    .menu-scrim {
        position: fixed;
        z-index: 25;
        inset: var(--tn-size-header) 0 0;
        display: block;
        border: 0;
        border-radius: 0;
        background: rgb(15 23 42 / 45%);
        cursor: pointer;
    }
}
@media (max-width: 35.99rem) {
    .header-actions {
        order: 3;
        width: 100%;
        padding-bottom: var(--tn-space-control);
    }
}
@media (prefers-reduced-motion: reduce) {
    .navigation {
        transition: none;
    }
}
</style>
