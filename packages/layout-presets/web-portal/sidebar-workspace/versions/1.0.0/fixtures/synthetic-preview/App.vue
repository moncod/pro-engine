<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import SidebarWorkspaceShell from '../../src/SidebarWorkspaceShell.vue';
import type { SidebarWorkspaceLanguage } from '../../src';
import { fixtureNavigation, pageLabels, type FixturePage } from './fixture';

const language = ref<SidebarWorkspaceLanguage>('en');
const page = ref<FixturePage>('dashboard');
const expanded = ref(true);
const drawerOpen = ref(false);
const pages: FixturePage[] = ['dashboard', 'list', 'form', 'detail'];
const groups = computed(() => fixtureNavigation(page.value));
const copy = computed(() =>
    language.value === 'km'
        ? {
              synthetic:
                  'ទិន្នន័យគំរូសិប្បនិម្មិត — សម្រាប់ការផ្ទៀងផ្ទាត់មានកម្រិតប៉ុណ្ណោះ',
              switchLanguage: 'ប្តូរទៅភាសាអង់គ្លេស',
              intro: 'ទិដ្ឋភាពខ្លីសម្រាប់ការគ្រប់គ្រងទ្រព្យសម្បត្តិ។',
              total: 'ទ្រព្យសម្បត្តិសរុប',
              active: 'កំពុងប្រើប្រាស់',
              review: 'ត្រូវពិនិត្យ',
              search: 'ស្វែងរក',
              code: 'លេខកូដ',
              name: 'ឈ្មោះ',
              save: 'រក្សាទុក',
              asset: 'កុំព្យូទ័រយួរដៃផ្នែកប្រតិបត្តិការ',
          }
        : {
              synthetic: 'Synthetic data — restricted validation only',
              switchLanguage: 'ប្តូរទៅភាសាខ្មែរ',
              intro: 'A focused administration view for the asset register.',
              total: 'Total assets',
              active: 'In service',
              review: 'Needs review',
              search: 'Search',
              code: 'Asset code',
              name: 'Name',
              save: 'Save asset',
              asset: 'Operations laptop',
          },
);

function readHash(): void {
    const candidate = window.location.hash.slice(1);
    if (pages.includes(candidate as FixturePage))
        page.value = candidate as FixturePage;
}
onMounted(() => {
    readHash();
    window.addEventListener('hashchange', readHash);
});
onBeforeUnmount(() => window.removeEventListener('hashchange', readHash));
</script>

<template>
    <SidebarWorkspaceShell
        v-model:expanded="expanded"
        v-model:drawer-open="drawerOpen"
        brand-name="Asset Register"
        :language="language"
        :groups="groups"
    >
        <template #topbar>
            <strong>{{ pageLabels[page][language] }}</strong>
            <button
                class="secondary"
                type="button"
                @click="language = language === 'en' ? 'km' : 'en'"
            >
                {{ copy.switchLanguage }}
            </button>
        </template>
        <div class="fixture-meta">
            <strong>{{ copy.synthetic }}</strong
            ><code>sidebar-workspace@1.0.0</code>
        </div>
        <header>
            <h1>{{ pageLabels[page][language] }}</h1>
            <p>{{ copy.intro }}</p>
        </header>
        <section
            v-if="page === 'dashboard'"
            class="dashboard"
            aria-label="Dashboard metrics"
        >
            <article>
                <span>{{ copy.total }}</span
                ><strong>128</strong>
            </article>
            <article>
                <span>{{ copy.active }}</span
                ><strong>117</strong>
            </article>
            <article>
                <span>{{ copy.review }}</span
                ><strong>11</strong>
            </article>
        </section>
        <section v-else-if="page === 'list'" class="card">
            <label>{{ copy.search }}<input value="AST" /></label>
            <table>
                <thead>
                    <tr>
                        <th>{{ copy.code }}</th>
                        <th>{{ copy.name }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><a href="#detail">AST-001</a></td>
                        <td>{{ copy.asset }}</td>
                    </tr>
                </tbody>
            </table>
        </section>
        <form v-else-if="page === 'form'" class="card" @submit.prevent>
            <label>{{ copy.code }}<input value="AST-003" /></label>
            <label>{{ copy.name }}<input :value="copy.asset" /></label>
            <button type="submit">{{ copy.save }}</button>
        </form>
        <dl v-else class="card">
            <div>
                <dt>{{ copy.code }}</dt>
                <dd>AST-001</dd>
            </div>
            <div>
                <dt>{{ copy.name }}</dt>
                <dd>{{ copy.asset }}</dd>
            </div>
        </dl>
    </SidebarWorkspaceShell>
</template>

<style scoped>
:global(*) {
    box-sizing: border-box;
}
:global(body) {
    margin: 0;
}
.fixture-meta {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    border: 1px solid #a7f3d0;
    border-radius: var(--sw-radius-control);
    background: #ecfdf5;
    color: #065f46;
    padding: 0.7rem;
}
header {
    margin: 1.5rem 0;
}
h1,
p,
dd {
    margin-top: 0;
}
.dashboard {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1rem;
}
.dashboard article,
.card {
    border: 1px solid var(--sw-color-border);
    border-radius: var(--sw-radius-panel);
    background: var(--sw-color-surface);
    padding: 1rem;
}
.dashboard article {
    display: grid;
    gap: 0.5rem;
}
.dashboard strong {
    font-size: 1.75rem;
}
.secondary,
form button {
    border: 1px solid var(--sw-color-border);
    border-radius: var(--sw-radius-control);
    background: var(--sw-color-surface);
    color: var(--sw-color-brand-strong);
    padding: 0.65rem 0.9rem;
    cursor: pointer;
}
label {
    display: grid;
    gap: 0.35rem;
    margin-bottom: 1rem;
}
input {
    width: 100%;
    border: 1px solid var(--sw-color-border);
    border-radius: var(--sw-radius-control);
    padding: 0.7rem;
    font: inherit;
}
table {
    width: 100%;
    border-collapse: collapse;
}
th,
td {
    border-bottom: 1px solid var(--sw-color-border);
    padding: 0.75rem;
    text-align: start;
}
@media (max-width: 40rem) {
    .dashboard {
        grid-template-columns: 1fr;
    }
    .fixture-meta {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
