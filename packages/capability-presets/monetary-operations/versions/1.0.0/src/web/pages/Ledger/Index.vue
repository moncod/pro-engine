<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../layouts/AppLayout.vue';

type Line = { account_code: string; debit: string; credit: string };
type Journal = {
    id: string;
    business_date: string;
    currency: string;
    status: string;
    reversal_of_id?: string | null;
    lines: Line[];
};
type Checker = { id: string; name: string };
type Reconciliation = {
    as_of: string;
    currency: string;
    accounts: Record<string, string>;
    net: string;
    reconciled: boolean;
};
const props = defineProps<{ journals: Journal[]; checkers: Checker[] }>();
const { t } = useI18n();
const journals = ref([...props.journals]);
const form = reactive({
    business_date: new Date().toISOString().slice(0, 10),
    currency: 'USD',
    debit_account: 'CASH',
    credit_account: 'SALES',
    amount: '',
});
const action = reactive({
    checker_id: props.checkers[0]?.id ?? '',
    business_date: form.business_date,
});
const processing = ref(''),
    error = ref(''),
    report = ref<Reconciliation | null>(null);

function displayDate(value: string) {
    return value.slice(0, 10);
}
function statusLabel(status: string) {
    if (status === 'draft') return t('ledger.statusDraft');
    if (status === 'posted') return t('ledger.statusPosted');

    return status;
}

async function run(key: string, operation: () => Promise<void>) {
    processing.value = key;
    error.value = '';
    try {
        await operation();
    } catch (exception) {
        error.value =
            axios.isAxiosError(exception) &&
            typeof exception.response?.data?.message === 'string'
                ? exception.response.data.message
                : t('ledger.failed');
    } finally {
        processing.value = '';
    }
}
async function createDraft() {
    await run('create', async () => {
        const response = await axios.post('/api/v1/ledger/journals', form);
        journals.value.unshift(response.data.data as Journal);
        form.amount = '';
    });
}
async function approve(journal: Journal) {
    await run(`approve:${journal.id}`, async () => {
        const response = await axios.post(
            `/api/v1/ledger/journals/${journal.id}/approve`,
        );
        Object.assign(journal, response.data.data);
    });
}
async function reverse(journal: Journal) {
    await run(`reverse:${journal.id}`, async () => {
        const response = await axios.post(
            `/api/v1/ledger/journals/${journal.id}/reverse`,
            action,
        );
        journals.value.unshift(response.data.data as Journal);
    });
}
async function closePeriod() {
    await run('close', async () => {
        await axios.post('/api/v1/ledger/close', {
            business_date: action.business_date,
        });
    });
}
async function reconcile() {
    await run('reconcile', async () => {
        const response = await axios.get('/api/v1/ledger/reconciliation', {
            params: {
                business_date: action.business_date,
                currency: form.currency,
            },
        });
        report.value = response.data.data as Reconciliation;
    });
}
</script>

<template>
    <Head :title="t('ledger.title')" />
    <AppLayout>
        <div class="page-heading">
            <div>
                <h1>{{ t('ledger.title') }}</h1>
                <p>{{ t('ledger.intro') }}</p>
            </div>
        </div>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <div class="ledger-grid">
            <form class="card form-card" @submit.prevent="createDraft">
                <h2>{{ t('ledger.create') }}</h2>
                <label for="ledger_date">{{ t('ledger.date') }}</label
                ><input
                    id="ledger_date"
                    v-model="form.business_date"
                    type="date"
                    required
                />
                <label for="ledger_currency">{{ t('ledger.currency') }}</label
                ><input
                    id="ledger_currency"
                    v-model.trim="form.currency"
                    pattern="[A-Z]{3}"
                    maxlength="3"
                    required
                />
                <label for="debit_account">{{ t('ledger.debitAccount') }}</label
                ><input
                    id="debit_account"
                    v-model.trim="form.debit_account"
                    required
                />
                <label for="credit_account">{{
                    t('ledger.creditAccount')
                }}</label
                ><input
                    id="credit_account"
                    v-model.trim="form.credit_account"
                    required
                />
                <label for="ledger_amount">{{ t('ledger.amount') }}</label
                ><input
                    id="ledger_amount"
                    v-model.trim="form.amount"
                    inputmode="decimal"
                    pattern="(?:0|[1-9][0-9]*)(?:\.[0-9]+)?"
                    required
                />
                <button class="button" :disabled="!!processing">
                    {{
                        processing === 'create'
                            ? t('ledger.processing')
                            : t('ledger.saveDraft')
                    }}
                </button>
            </form>
            <section class="card form-card">
                <h2>{{ t('ledger.controls') }}</h2>
                <label for="checker">{{ t('ledger.checker') }}</label
                ><select id="checker" v-model="action.checker_id">
                    <option
                        v-for="checker in checkers"
                        :key="checker.id"
                        :value="checker.id"
                    >
                        {{ checker.name }}
                    </option>
                </select>
                <label for="action_date">{{ t('ledger.date') }}</label
                ><input
                    id="action_date"
                    v-model="action.business_date"
                    type="date"
                    required
                />
                <button
                    class="button secondary"
                    :disabled="!!processing"
                    @click="reconcile"
                >
                    {{ t('ledger.reconcile') }}
                </button>
                <button
                    class="button secondary"
                    :disabled="!!processing"
                    @click="closePeriod"
                >
                    {{ t('ledger.close') }}
                </button>
                <div v-if="report" class="result-card" aria-live="polite">
                    <strong
                        >{{ t('ledger.net') }}: {{ report.net }}
                        {{ report.currency }}</strong
                    >
                    <p>
                        {{
                            report.reconciled
                                ? t('ledger.reconciled')
                                : t('ledger.notReconciled')
                        }}
                    </p>
                </div>
            </section>
        </div>
        <section class="card table-scroll ledger-list">
            <h2>{{ t('ledger.journals') }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ t('ledger.date') }}</th>
                        <th>{{ t('ledger.status') }}</th>
                        <th>{{ t('ledger.lines') }}</th>
                        <th>{{ t('ledger.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="journal in journals" :key="journal.id">
                        <td>
                            {{ displayDate(journal.business_date)
                            }}<br /><code>{{ journal.id }}</code>
                        </td>
                        <td>{{ statusLabel(journal.status) }}</td>
                        <td>
                            <span
                                v-for="line in journal.lines"
                                :key="line.account_code"
                                class="ledger-line"
                                >{{ line.account_code }}: {{ line.debit }} /
                                {{ line.credit }}</span
                            >
                        </td>
                        <td>
                            <div class="row-actions">
                                <button
                                    v-if="journal.status === 'draft'"
                                    class="button"
                                    :disabled="!!processing"
                                    @click="approve(journal)"
                                >
                                    {{ t('ledger.approve') }}</button
                                ><button
                                    v-if="
                                        journal.status === 'posted' &&
                                        !journal.reversal_of_id
                                    "
                                    class="button secondary"
                                    :disabled="
                                        !!processing || !action.checker_id
                                    "
                                    @click="reverse(journal)"
                                >
                                    {{ t('ledger.reverse') }}
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="!journals.length">{{ t('ledger.empty') }}</p>
        </section>
    </AppLayout>
</template>
