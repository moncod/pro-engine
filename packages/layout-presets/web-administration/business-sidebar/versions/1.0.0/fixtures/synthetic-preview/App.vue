<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BusinessSidebarShell from '../../src/BusinessSidebarShell.vue';
import { fixtureNavigation, pageLabels, type FixturePage } from './fixture';
import type { BusinessSidebarLanguage } from '../../src';

const language = ref<BusinessSidebarLanguage>('en');
const page = ref<FixturePage>('dashboard');
const collapsed = ref(false);
const drawerOpen = ref(false);
const pages: FixturePage[] = ['dashboard', 'list', 'form', 'detail'];

const copy = computed(() =>
    language.value === 'km'
        ? {
              synthetic:
                  'ទិន្នន័យគំរូសិប្បនិម្មិត — សម្រាប់ការផ្ទៀងផ្ទាត់មានកម្រិតប៉ុណ្ណោះ',
              switchLanguage: 'ប្តូរទៅភាសាអង់គ្លេស',
              intro: 'គ្រប់គ្រង និងតាមដានទ្រព្យសម្បត្តិរបស់គម្រោង។',
              total: 'ទ្រព្យសម្បត្តិសរុប',
              active: 'កំពុងប្រើប្រាស់',
              review: 'ត្រូវពិនិត្យ',
              recent: 'ទ្រព្យសម្បត្តិថ្មីៗ',
              create: 'បង្កើតថ្មី',
              search: 'ស្វែងរក',
              code: 'លេខកូដ',
              name: 'ឈ្មោះ',
              acquired: 'កាលបរិច្ឆេទទទួលបាន',
              description: 'ការពិពណ៌នា',
              status: 'ស្ថានភាព',
              location: 'ទីតាំង',
              value: 'តម្លៃកត់ត្រា',
              save: 'រក្សាទុក',
              asset: 'កុំព្យូទ័រយួរដៃផ្នែកប្រតិបត្តិការ',
              sample: 'ឧបករណ៍គំរូសម្រាប់ការមើលប្លង់តែប៉ុណ្ណោះ។',
          }
        : {
              synthetic: 'Synthetic data — restricted validation only',
              switchLanguage: 'ប្តូរទៅភាសាខ្មែរ',
              intro: 'Manage and track the project asset register.',
              total: 'Total assets',
              active: 'In service',
              review: 'Needs review',
              recent: 'Recent assets',
              create: 'Create new',
              search: 'Search',
              code: 'Asset code',
              name: 'Name',
              acquired: 'Acquired on',
              description: 'Description',
              status: 'Status',
              location: 'Location',
              value: 'Recorded value',
              save: 'Save asset',
              asset: 'Operations laptop',
              sample: 'Synthetic equipment used only to validate the layout.',
          },
);

const groups = computed(() => fixtureNavigation(page.value));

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
    <BusinessSidebarShell
        v-model:collapsed="collapsed"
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
            <strong>{{ copy.synthetic }}</strong>
            <code>business-sidebar@1.0.0</code>
        </div>
        <header class="page-heading">
            <div>
                <h1>{{ pageLabels[page][language] }}</h1>
                <p>{{ copy.intro }}</p>
            </div>
            <a v-if="page === 'list'" class="primary" href="#form">{{
                copy.create
            }}</a>
        </header>

        <section
            v-if="page === 'dashboard'"
            class="dashboard-grid"
            aria-label="Dashboard metrics"
        >
            <article class="metric">
                <span>{{ copy.total }}</span
                ><strong>128</strong>
            </article>
            <article class="metric">
                <span>{{ copy.active }}</span
                ><strong>117</strong>
            </article>
            <article class="metric">
                <span>{{ copy.review }}</span
                ><strong>11</strong>
            </article>
            <article class="card wide">
                <h2>{{ copy.recent }}</h2>
                <p>AST-001 · {{ copy.asset }}</p>
                <p>AST-002 · Project monitor</p>
            </article>
        </section>

        <section v-else-if="page === 'list'" class="card">
            <form class="search" @submit.prevent>
                <input :aria-label="copy.search" value="AST" /><button
                    type="submit"
                >
                    {{ copy.search }}
                </button>
            </form>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>{{ copy.code }}</th>
                            <th>{{ copy.name }}</th>
                            <th>{{ copy.acquired }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><a href="#detail">AST-001</a></td>
                            <td>{{ copy.asset }}</td>
                            <td>2026-10-20</td>
                        </tr>
                        <tr>
                            <td>AST-002</td>
                            <td>Project monitor</td>
                            <td>2026-10-18</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <form
            v-else-if="page === 'form'"
            class="card form-grid"
            @submit.prevent
        >
            <label>{{ copy.code }}<input value="AST-003" /></label>
            <label>{{ copy.name }}<input :value="copy.asset" /></label>
            <label class="full"
                >{{ copy.description }}<textarea :value="copy.sample" />
            </label>
            <label
                >{{ copy.acquired }}<input type="date" value="2026-10-21"
            /></label>
            <div class="full">
                <button type="submit">{{ copy.save }}</button>
            </div>
        </form>

        <dl v-else class="card detail-grid">
            <div>
                <dt>{{ copy.code }}</dt>
                <dd>AST-001</dd>
            </div>
            <div>
                <dt>{{ copy.name }}</dt>
                <dd>{{ copy.asset }}</dd>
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
                <dd>{{ copy.sample }}</dd>
            </div>
        </dl>
    </BusinessSidebarShell>
</template>

<style scoped>
:global(*) {
    box-sizing: border-box;
}
:global(body) {
    margin: 0;
}
.fixture-meta,
.page-heading,
.search {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}
.fixture-meta {
    border: 1px solid #a7f3d0;
    border-radius: var(--bs-radius-control);
    background: #ecfdf5;
    color: #065f46;
    padding: 0.65rem 0.8rem;
    font-size: 0.78rem;
}
.page-heading {
    margin: 1.5rem 0;
    align-items: end;
}
h1,
h2,
p,
dd {
    margin-top: 0;
}
h1 {
    margin-bottom: 0.35rem;
}
h2 {
    font-size: 1rem;
}
.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1rem;
}
.card,
.metric {
    border: 1px solid var(--bs-color-border);
    border-radius: var(--bs-radius-card);
    background: var(--bs-color-surface);
    padding: 1rem;
    box-shadow: var(--bs-shadow-raised);
}
.metric {
    display: grid;
    gap: 0.6rem;
}
.metric strong {
    font-size: 1.75rem;
}
.wide {
    grid-column: 1/-1;
}
.primary,
button {
    border: 0;
    border-radius: var(--bs-radius-control);
    background: var(--bs-color-brand);
    color: white;
    padding: 0.7rem 1rem;
    font: inherit;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}
.secondary {
    background: var(--bs-color-surface);
    color: var(--bs-color-brand-strong);
    border: 1px solid var(--bs-color-border);
}
input,
textarea {
    width: 100%;
    border: 1px solid var(--bs-color-border);
    border-radius: var(--bs-radius-control);
    padding: 0.7rem;
    font: inherit;
}
textarea {
    min-height: 7rem;
    resize: vertical;
}
.search {
    justify-content: start;
}
.search input {
    max-width: 24rem;
}
.table-scroll {
    overflow-x: auto;
}
table {
    width: 100%;
    margin-top: 1rem;
    border-collapse: collapse;
}
th,
td {
    border-bottom: 1px solid var(--bs-color-border);
    padding: 0.8rem;
    text-align: start;
}
.form-grid,
.detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}
label {
    display: grid;
    gap: 0.4rem;
}
.full {
    grid-column: 1/-1;
}
dt {
    color: var(--bs-color-text-muted);
    font-size: 0.8rem;
}
dd {
    margin-inline-start: 0;
    margin-bottom: 1rem;
    font-weight: 650;
}
@media (max-width: 47.99rem) {
    .dashboard-grid,
    .form-grid,
    .detail-grid {
        grid-template-columns: 1fr;
    }
    .full {
        grid-column: auto;
    }
    .page-heading {
        align-items: start;
        flex-direction: column;
    }
}
</style>
