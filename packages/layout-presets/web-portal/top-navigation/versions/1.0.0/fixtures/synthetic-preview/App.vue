<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TopNavigationShell from '../../src/TopNavigationShell.vue';
import type { TopNavigationLanguage } from '../../src';
import { fixtureNavigation, pageLabels, type FixturePage } from './fixture';

const language = ref<TopNavigationLanguage>('en');
const page = ref<FixturePage>('dashboard');
const menuOpen = ref(false);
const pages: FixturePage[] = ['dashboard', 'list', 'form', 'detail'];
const destinations = computed(() => fixtureNavigation(page.value));

const copy = computed(() =>
    language.value === 'km'
        ? {
              synthetic:
                  'ទិន្នន័យគំរូសិប្បនិម្មិត — សម្រាប់ការផ្ទៀងផ្ទាត់មានកម្រិតប៉ុណ្ណោះ',
              switchLanguage: 'ប្តូរទៅភាសាអង់គ្លេស',
              intro: 'ស្វែងរកសេវាកម្ម និងតាមដានសំណើរបស់អ្នក។',
              available: 'សេវាកម្មដែលមាន',
              active: 'សំណើកំពុងដំណើរការ',
              completed: 'សំណើបានបញ្ចប់',
              recent: 'សកម្មភាពថ្មីៗ',
              service: 'សេវាកម្ម',
              category: 'ប្រភេទ',
              action: 'សកម្មភាព',
              apply: 'ដាក់សំណើ',
              subject: 'ប្រធានបទ',
              description: 'ការពិពណ៌នា',
              submit: 'បញ្ជូនសំណើ',
              reference: 'លេខយោង',
              status: 'ស្ថានភាព',
              submitted: 'បានដាក់នៅ',
          }
        : {
              synthetic: 'Synthetic data — restricted validation only',
              switchLanguage: 'ប្តូរទៅភាសាខ្មែរ',
              intro: 'Find services and track your requests.',
              available: 'Available services',
              active: 'Active requests',
              completed: 'Completed requests',
              recent: 'Recent activity',
              service: 'Service',
              category: 'Category',
              action: 'Action',
              apply: 'Apply',
              subject: 'Subject',
              description: 'Description',
              submit: 'Submit request',
              reference: 'Reference',
              status: 'Status',
              submitted: 'Submitted on',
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
    <TopNavigationShell
        v-model:menu-open="menuOpen"
        brand-name="Citizen Services"
        :language="language"
        :destinations="destinations"
    >
        <template #actions>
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
            <code>top-navigation@1.0.0</code>
        </div>
        <header class="page-heading">
            <div>
                <h1>{{ pageLabels[page][language] }}</h1>
                <p>{{ copy.intro }}</p>
            </div>
            <a v-if="page === 'list'" class="primary" href="#form">{{
                copy.apply
            }}</a>
        </header>

        <section v-if="page === 'dashboard'" class="dashboard-grid">
            <article class="metric">
                <span>{{ copy.available }}</span
                ><strong>24</strong>
            </article>
            <article class="metric">
                <span>{{ copy.active }}</span
                ><strong>3</strong>
            </article>
            <article class="metric">
                <span>{{ copy.completed }}</span
                ><strong>18</strong>
            </article>
            <article class="card wide">
                <h2>{{ copy.recent }}</h2>
                <p>REQ-2026-104 · {{ copy.status }}: In review</p>
            </article>
        </section>

        <section v-else-if="page === 'list'" class="card table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>{{ copy.service }}</th>
                        <th>{{ copy.category }}</th>
                        <th>{{ copy.action }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Registration certificate</td>
                        <td>Business</td>
                        <td>
                            <a href="#form">{{ copy.apply }}</a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <form
            v-else-if="page === 'form'"
            class="card form-grid"
            @submit.prevent
        >
            <label
                >{{ copy.subject }}<input value="Registration certificate"
            /></label>
            <label
                >{{ copy.description
                }}<textarea
                    value="Synthetic request for layout validation only."
                />
            </label>
            <button type="submit">{{ copy.submit }}</button>
        </form>

        <dl v-else class="card detail-grid">
            <div>
                <dt>{{ copy.reference }}</dt>
                <dd>REQ-2026-104</dd>
            </div>
            <div>
                <dt>{{ copy.status }}</dt>
                <dd>In review</dd>
            </div>
            <div>
                <dt>{{ copy.submitted }}</dt>
                <dd>2026-10-21</dd>
            </div>
        </dl>
    </TopNavigationShell>
</template>

<style scoped>
:global(*) {
    box-sizing: border-box;
}
:global(body) {
    margin: 0;
}
.fixture-meta,
.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}
.fixture-meta {
    border: 1px solid #bae6fd;
    border-radius: var(--tn-radius-control);
    background: #f0f9ff;
    color: #075985;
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
    border: 1px solid var(--tn-color-border);
    border-radius: var(--tn-radius-card);
    background: var(--tn-color-surface);
    padding: 1rem;
}
.metric {
    display: grid;
    gap: 0.5rem;
}
.metric strong {
    font-size: 1.75rem;
}
.wide {
    grid-column: 1 / -1;
}
.primary,
button {
    border: 0;
    border-radius: var(--tn-radius-control);
    background: var(--tn-color-brand);
    color: white;
    cursor: pointer;
    padding: 0.7rem 1rem;
    text-decoration: none;
}
.secondary {
    border: 1px solid var(--tn-color-border);
    background: var(--tn-color-surface);
    color: var(--tn-color-text);
}
.table-scroll {
    overflow-x: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
}
th,
td {
    border-bottom: 1px solid var(--tn-color-border);
    padding: 0.75rem;
    text-align: start;
}
.form-grid,
.detail-grid {
    display: grid;
    gap: 1rem;
}
label {
    display: grid;
    gap: 0.4rem;
}
input,
textarea {
    min-height: 2.75rem;
    border: 1px solid var(--tn-color-border);
    border-radius: var(--tn-radius-control);
    padding: 0.65rem;
    font: inherit;
}
textarea {
    min-height: 7rem;
}
.detail-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
dt {
    color: var(--tn-color-text-muted);
}
dd {
    margin-left: 0;
    font-weight: 700;
}
@media (max-width: 47.99rem) {
    .dashboard-grid,
    .detail-grid {
        grid-template-columns: 1fr;
    }
    .page-heading {
        align-items: stretch;
        flex-direction: column;
    }
}
</style>
