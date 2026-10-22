<script setup lang="ts">
import { computed } from 'vue';
type Language = 'en' | 'km';
type Page = 'dashboard' | 'list' | 'form' | 'detail';
type Viewport = 'desktop' | 'tablet' | 'phone';
type Layout =
    | 'top-navigation'
    | 'compact-sidebar'
    | 'business-sidebar'
    | 'sidebar-workspace'
    | 'adaptive-bottom-navigation'
    | 'adaptive-drawer-navigation';
const props = defineProps<{
    brandName: string;
    homeLabel: string;
    language: Language;
    page: Page;
    viewport: Viewport;
    layout: Layout;
}>();
const copy = computed(() =>
    props.language === 'km'
        ? {
              language: 'English',
              signOut: 'ចាកចេញ',
              synthetic: 'ទិន្នន័យគំរូសិប្បនិម្មិត',
              dashboard: 'ទំព័រដើម',
              list: 'បញ្ជីទ្រព្យសម្បត្តិ',
              form: 'បង្កើតទ្រព្យសម្បត្តិ',
              detail: 'ព័ត៌មានលម្អិត',
              intro: 'គ្រប់គ្រង និងតាមដានទ្រព្យសម្បត្តិរបស់គម្រោង។',
              total: 'សរុប',
              active: 'កំពុងប្រើ',
              attention: 'ត្រូវពិនិត្យ',
              recent: 'ទ្រព្យសម្បត្តិថ្មីៗ',
              create: 'បង្កើតថ្មី',
              search: 'ស្វែងរក',
              code: 'លេខកូដ',
              name: 'ឈ្មោះ',
              acquired: 'កាលបរិច្ឆេទទទួលបាន',
              description: 'ការពិពណ៌នា',
              save: 'រក្សាទុក',
              status: 'ស្ថានភាព',
              location: 'ទីតាំង',
              value: 'តម្លៃកត់ត្រា',
              assetName: 'កុំព្យូទ័រយួរដៃផ្នែកប្រតិបត្តិការ',
              assetDescription: 'ឧបករណ៍គំរូសម្រាប់ការមើលប្លង់ប៉ុណ្ណោះ។',
          }
        : {
              language: 'ខ្មែរ',
              signOut: 'Sign out',
              synthetic: 'Synthetic preview data',
              dashboard: 'Dashboard',
              list: 'Assets',
              form: 'Create asset',
              detail: 'Asset details',
              intro: 'Manage and track the project asset register.',
              total: 'Total assets',
              active: 'In service',
              attention: 'Needs review',
              recent: 'Recent assets',
              create: 'Create asset',
              search: 'Search',
              code: 'Asset code',
              name: 'Name',
              acquired: 'Acquired on',
              description: 'Description',
              save: 'Save asset',
              status: 'Status',
              location: 'Location',
              value: 'Recorded value',
              assetName: 'Operations laptop',
              assetDescription:
                  'Synthetic equipment used only to preview the layout.',
          },
);
const title = computed(() =>
    props.page === 'list' ? props.homeLabel : copy.value[props.page],
);
const sideNavigation = computed(
    () =>
        ['compact-sidebar', 'business-sidebar', 'sidebar-workspace'].includes(
            props.layout,
        ) ||
        (['adaptive-bottom-navigation', 'adaptive-drawer-navigation'].includes(
            props.layout,
        ) &&
            props.viewport !== 'phone'),
);
const bottomNavigation = computed(
    () =>
        props.layout === 'adaptive-bottom-navigation' &&
        props.viewport === 'phone',
);
</script>

<template>
    <div class="preset-preview-frame" :class="`preview-${viewport}`">
        <div
            class="preset-preview"
            :class="`layout-${layout}`"
            :lang="language"
        >
            <header class="preview-topbar">
                <strong class="preview-brand">{{ brandName }}</strong>
                <span
                    v-if="
                        layout === 'adaptive-drawer-navigation' &&
                        viewport === 'phone'
                    "
                    class="preview-button secondary"
                    aria-hidden="true"
                    >☰</span
                >
                <nav aria-label="Preview account and language">
                    <span class="preview-button secondary">{{
                        copy.language
                    }}</span
                    ><span class="preview-button secondary">{{
                        copy.signOut
                    }}</span>
                </nav>
            </header>
            <aside v-if="sideNavigation" class="preview-sidebar">
                <strong>{{ homeLabel }}</strong>
                <span>{{ copy.dashboard }}</span>
                <span>{{ copy.list }}</span>
                <span>{{ copy.form }}</span>
            </aside>
            <main class="preview-page">
                <div class="preview-meta">
                    <span>{{ copy.synthetic }}</span
                    ><code>{{ layout }}@1.0.0</code>
                </div>
                <div class="preview-heading">
                    <div>
                        <h5>{{ title }}</h5>
                        <p>{{ copy.intro }}</p>
                    </div>
                    <span v-if="page === 'list'" class="preview-button">{{
                        copy.create
                    }}</span>
                </div>
                <section v-if="page === 'dashboard'" class="preview-dashboard">
                    <article>
                        <span>{{ copy.total }}</span
                        ><strong>128</strong>
                    </article>
                    <article>
                        <span>{{ copy.active }}</span
                        ><strong>117</strong>
                    </article>
                    <article>
                        <span>{{ copy.attention }}</span
                        ><strong>11</strong>
                    </article>
                    <div class="preview-card preview-wide">
                        <strong>{{ copy.recent }}</strong>
                        <div class="preview-row">
                            <span>AST-001</span><b>{{ copy.assetName }}</b
                            ><span>2026-10-20</span>
                        </div>
                        <div class="preview-row">
                            <span>AST-002</span><b>Project monitor</b
                            ><span>2026-10-18</span>
                        </div>
                    </div>
                </section>
                <section v-else-if="page === 'list'" class="preview-card">
                    <div class="preview-search">
                        <span>AST</span
                        ><span class="preview-button">{{ copy.search }}</span>
                    </div>
                    <div class="preview-table">
                        <div class="preview-row preview-table-head">
                            <b>{{ copy.code }}</b
                            ><b>{{ copy.name }}</b
                            ><b>{{ copy.acquired }}</b>
                        </div>
                        <div class="preview-row">
                            <a>AST-001</a><span>{{ copy.assetName }}</span
                            ><span>2026-10-20</span>
                        </div>
                        <div class="preview-row">
                            <a>AST-002</a><span>Project monitor</span
                            ><span>2026-10-18</span>
                        </div>
                    </div>
                </section>
                <section
                    v-else-if="page === 'form'"
                    class="preview-card preview-form"
                >
                    <label>{{ copy.code }}<span>AST-003</span></label
                    ><label
                        >{{ copy.name }}<span>{{ copy.assetName }}</span></label
                    ><label
                        >{{ copy.description
                        }}<span class="preview-textarea">{{
                            copy.assetDescription
                        }}</span></label
                    ><label>{{ copy.acquired }}<span>2026-10-21</span></label
                    ><span class="preview-button">{{ copy.save }}</span>
                </section>
                <section v-else class="preview-card preview-detail">
                    <dl>
                        <div>
                            <dt>{{ copy.code }}</dt>
                            <dd>AST-001</dd>
                        </div>
                        <div>
                            <dt>{{ copy.name }}</dt>
                            <dd>{{ copy.assetName }}</dd>
                        </div>
                        <div>
                            <dt>{{ copy.status }}</dt>
                            <dd>{{ copy.active }}</dd>
                        </div>
                        <div>
                            <dt>{{ copy.location }}</dt>
                            <dd>Phnom Penh</dd>
                        </div>
                        <div>
                            <dt>{{ copy.value }}</dt>
                            <dd>USD 1,250.00</dd>
                        </div>
                        <div>
                            <dt>{{ copy.description }}</dt>
                            <dd>{{ copy.assetDescription }}</dd>
                        </div>
                    </dl>
                </section>
            </main>
            <nav
                v-if="bottomNavigation"
                class="preview-bottom-navigation"
                aria-label="Mobile preview navigation"
            >
                <strong>{{ copy.dashboard }}</strong>
                <span>{{ copy.list }}</span>
                <span>{{ copy.form }}</span>
            </nav>
        </div>
    </div>
</template>

<style scoped>
.preset-preview-frame {
    margin-inline: auto;
    overflow: hidden;
    border: 1px solid #cbd5e1;
    border-radius: 0.75rem;
    background: #eef2f5;
    box-shadow: 0 12px 30px rgb(18 54 39 / 8%);
    transition: max-width 0.2s ease;
}
.preview-desktop {
    max-width: 100%;
}
.preview-tablet {
    max-width: 48rem;
}
.preview-phone {
    max-width: 23rem;
}
.preset-preview {
    display: grid;
    grid-template-areas:
        'header'
        'main';
    grid-template-rows: auto 1fr;
    min-height: 30rem;
    background: #f5f7f6;
    color: #17201c;
    font-family: 'Noto Sans Khmer', system-ui, sans-serif;
    font-size: 0.75rem;
}
.preview-topbar {
    grid-area: header;
    display: flex;
    min-height: 3.5rem;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    border-bottom: 1px solid #dce5e0;
    background: #fff;
    padding: 0.65rem 1rem;
}
.preview-sidebar {
    grid-area: sidebar;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    border-right: 1px solid #dce5e0;
    background: #fff;
    padding: 1rem 0.75rem;
    color: #365148;
}
.preview-sidebar strong {
    border-radius: 0.4rem;
    background: #dff3e9;
    color: #075e45;
    padding: 0.55rem;
}
.preset-preview:has(.preview-sidebar) {
    grid-template-areas:
        'header header'
        'sidebar main';
    grid-template-columns: minmax(7.5rem, 11rem) 1fr;
}
.layout-compact-sidebar:has(.preview-sidebar),
.layout-adaptive-bottom-navigation:has(.preview-sidebar) {
    grid-template-columns: 5.25rem 1fr;
}
.layout-compact-sidebar .preview-sidebar span,
.layout-adaptive-bottom-navigation .preview-sidebar span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.preview-topbar nav {
    display: flex;
    gap: 0.4rem;
}
.preview-brand {
    color: #087f5b;
    font-size: 0.9rem;
}
.preview-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 0.4rem;
    background: #087f5b;
    color: #fff;
    font-weight: 650;
    padding: 0.48rem 0.68rem;
}
.preview-button.secondary {
    background: #edf5f1;
    color: #075e45;
}
.preview-page {
    grid-area: main;
    padding: 1.25rem;
}
.preview-bottom-navigation {
    position: sticky;
    bottom: 0;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.25rem;
    border-top: 1px solid #dce5e0;
    background: #fff;
    padding: 0.6rem;
    text-align: center;
    color: #52615a;
}
.preview-bottom-navigation strong {
    color: #087f5b;
}
.preview-meta {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0.4rem;
    margin-bottom: 1rem;
    color: #52615a;
    font-size: 0.65rem;
}
.preview-meta span {
    border-radius: 999px;
    background: #fff3cd;
    color: #725800;
    padding: 0.25rem 0.5rem;
}
.preview-meta code {
    overflow-wrap: anywhere;
}
.preview-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}
.preview-heading h5 {
    margin: 0;
    font-size: 1.25rem;
}
.preview-heading p {
    margin: 0.3rem 0 0;
    color: #52615a;
}
.preview-card,
.preview-dashboard article {
    border: 1px solid #dce5e0;
    border-radius: 0.65rem;
    background: #fff;
    padding: 1rem;
    box-shadow: 0 10px 30px rgb(18 54 39 / 5%);
}
.preview-dashboard {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
}
.preview-dashboard article {
    display: grid;
    gap: 0.4rem;
}
.preview-dashboard article span {
    color: #52615a;
}
.preview-dashboard article strong {
    font-size: 1.4rem;
}
.preview-wide {
    grid-column: 1/-1;
}
.preview-row {
    display: grid;
    grid-template-columns: 0.8fr 1.5fr 1fr;
    gap: 0.75rem;
    border-bottom: 1px solid #e3eae6;
    padding: 0.7rem 0.35rem;
}
.preview-row:last-child {
    border-bottom: 0;
}
.preview-row a {
    color: #087f5b;
    font-weight: 650;
}
.preview-search {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 0.6rem;
    margin-bottom: 0.75rem;
}
.preview-search > span:first-child,
.preview-form label > span {
    border: 1px solid #aabbb2;
    border-radius: 0.4rem;
    background: #fff;
    padding: 0.55rem;
}
.preview-table {
    overflow-x: auto;
}
.preview-table-head {
    color: #405148;
}
.preview-form {
    display: grid;
    max-width: 34rem;
    gap: 0.65rem;
}
.preview-form label {
    display: grid;
    gap: 0.3rem;
    font-weight: 650;
}
.preview-form label > span {
    font-weight: 400;
}
.preview-form .preview-textarea {
    min-height: 4rem;
}
.preview-form > .preview-button {
    justify-self: start;
}
.preview-detail dl {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
    margin: 0;
}
.preview-detail dt {
    color: #52615a;
}
.preview-detail dd {
    margin: 0.2rem 0 0;
    font-weight: 650;
}
.preview-phone .preview-topbar,
.preview-phone .preview-heading {
    align-items: stretch;
    flex-direction: column;
}
.preview-phone .preview-topbar nav {
    flex-wrap: wrap;
}
.preview-phone .preview-page {
    padding: 0.85rem;
}
.preview-phone .preview-dashboard {
    grid-template-columns: 1fr;
}
.preview-phone .preview-wide {
    grid-column: auto;
}
.preview-phone .preview-row {
    grid-template-columns: 1fr;
}
.preview-phone .preview-table-head {
    display: none;
}
.preview-phone .preview-detail dl {
    grid-template-columns: 1fr;
}
.preview-phone .preview-meta {
    display: grid;
}
.preview-phone .preview-heading > .preview-button {
    align-self: start;
}
@media (max-width: 640px) {
    .preview-tablet .preview-topbar,
    .preview-tablet .preview-heading {
        align-items: stretch;
        flex-direction: column;
    }
    .preview-tablet .preview-dashboard {
        grid-template-columns: 1fr;
    }
    .preview-tablet .preview-wide {
        grid-column: auto;
    }
}
</style>
