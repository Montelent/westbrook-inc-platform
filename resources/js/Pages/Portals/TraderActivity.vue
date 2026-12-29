<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type UserSummary = { id: number; name: string; email?: string };
type Mandate = { uuid: string; mandate_code: string; name: string };
type Assignment = { uuid: string; effective_from: string; effective_to: string | null; mandate?: Mandate };
type Activity = {
    uuid: string; activity_code: string; trade_date: string; executed_at: string; instrument_name: string;
    instrument_code: string | null; side: 'buy' | 'sell'; quantity: string; execution_price: string;
    currency_code: string; broker_reference: string | null; source_type: string; source_reference: string;
    source_note: string; status: string; review_note: string | null; profile?: { trader_code: string; user?: UserSummary };
    mandate?: Mandate; assignment?: Assignment; creator?: UserSummary; reviewer?: UserSummary;
};
type Summary = { currency_code: string; status: string; record_count: number };
const props = defineProps<{
    profile: { uuid: string; trader_code: string; status: string } | null;
    assignments: Assignment[];
    ownRecords: Activity[];
    managementRecords: Activity[];
    summary: Summary[];
    filters: { from?: string | null; to?: string | null; status?: string | null; currency_code?: string | null };
    permissions: { createOwn: boolean; submitOwn: boolean; managementRead: boolean; verify: boolean };
}>();

const form = useForm({
    assignment_uuid: '',
    trade_date: '',
    executed_at: '',
    instrument_name: '',
    instrument_code: '',
    side: 'buy',
    quantity: '',
    execution_price: '',
    currency_code: 'USD',
    broker_reference: '',
    source_type: 'broker_statement',
    source_reference: '',
    source_note: '',
    update_note: '',
});
const editingUuid = ref('');
const filters = useForm({
    from: props.filters.from || '',
    to: props.filters.to || '',
    status: props.filters.status || '',
    currency_code: props.filters.currency_code || '',
});
function resetEditor() {
    form.reset();
    form.assignment_uuid = props.assignments[0]?.uuid || '';
    editingUuid.value = '';
}
function saveActivity() {
    if (editingUuid.value) {
        form.put('/trading/activity/' + editingUuid.value + '/draft', { onSuccess: resetEditor });
        return;
    }
    form.post('/trading/activity', { onSuccess: resetEditor });
}
function editActivity(record: Activity) {
    editingUuid.value = record.uuid;
    form.assignment_uuid = record.assignment?.uuid || '';
    form.trade_date = record.trade_date;
    form.executed_at = record.executed_at.slice(0, 16);
    form.instrument_name = record.instrument_name;
    form.instrument_code = record.instrument_code || '';
    form.side = record.side;
    form.quantity = record.quantity;
    form.execution_price = record.execution_price;
    form.currency_code = record.currency_code;
    form.broker_reference = record.broker_reference || '';
    form.source_type = record.source_type;
    form.source_reference = record.source_reference;
    form.source_note = record.source_note;
    form.update_note = '';
}
function submitActivity(uuid: string) {
    if (window.confirm('Submit this activity record for independent source review? It will become read-only.')) {
        router.post('/trading/activity/' + uuid + '/submit', {});
    }
}
function reviewActivity(uuid: string, decision: 'verify' | 'reject') {
    const note = window.prompt('Enter the independent review note (minimum 8 characters):');
    if (!note || note.trim().length < 8) return;
    router.post('/trading/management/activity/' + uuid + '/review', { decision, note });
}
function applyFilters() {
    router.get('/trading/activity', filters.data(), { preserveState: true, preserveScroll: true });
}
function clearFilters() {
    filters.reset();
    router.get('/trading/activity', {}, { preserveState: true, preserveScroll: true });
}
function labelStatus(status: string) { return status.replace('_', ' '); }
</script>

<template>
    <Head title="Trader activity register" />
    <main class="min-h-screen bg-slate-950 p-4 text-slate-100 sm:p-8">
        <div class="mx-auto max-w-7xl space-y-8">
            <header>
                <a href="/trading" class="text-xs text-emerald-300 hover:underline">← Back to trader portal</a>
                <p class="mt-4 text-xs font-semibold uppercase tracking-[0.2em] text-emerald-400">WESTBROOK INC. · Phase 2 · Step 14</p>
                <h1 class="mt-2 text-3xl font-semibold">Trader activity register</h1>
                <p class="mt-2 max-w-3xl text-sm text-slate-400">Manually reported activity linked to approved mandates. Records remain self-reported until an authorised reviewer examines the stated source.</p>
                <p class="mt-2 text-xs text-amber-300">This register does not execute trades, confirm custody, allocate investor capital or calculate P&amp;L, returns or trader performance.</p>
                <a href="/notifications" class="mt-3 inline-flex text-xs text-emerald-300 hover:underline">Open notifications →</a>
            </header>

            <section v-if="permissions.createOwn && profile?.status === 'approved' && assignments.length" class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-lg font-semibold">{{ editingUuid ? 'Update activity draft' : 'Record activity' }}</h2><p class="mt-1 text-xs text-slate-400">Only active assignments and their effective dates are available.</p></div>
                    <button v-if="editingUuid" @click="resetEditor" type="button" class="text-xs text-slate-400 hover:text-white">Cancel editing</button>
                </div>
                <form class="mt-4 grid gap-3 md:grid-cols-2 lg:grid-cols-3" @submit.prevent="saveActivity">
                    <label class="text-xs text-slate-400 lg:col-span-3">Approved mandate assignment
                        <select v-model="form.assignment_uuid" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm">
                            <option value="">Select an active mandate</option>
                            <option v-for="assignment in assignments" :key="assignment.uuid" :value="assignment.uuid">{{ assignment.mandate?.mandate_code }} · {{ assignment.mandate?.name }}</option>
                        </select>
                    </label>
                    <label class="text-xs text-slate-400">Trade date<input v-model="form.trade_date" type="date" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Execution date/time<input v-model="form.executed_at" type="datetime-local" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Side<select v-model="form.side" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="buy">Buy</option><option value="sell">Sell</option></select></label>
                    <label class="text-xs text-slate-400">Instrument name<input v-model="form.instrument_name" required maxlength="160" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Instrument code / ticker<input v-model="form.instrument_code" maxlength="80" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Quantity<input v-model="form.quantity" inputmode="decimal" placeholder="e.g. 125.50000000" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm tabular-nums" /></label>
                    <label class="text-xs text-slate-400">Execution price<input v-model="form.execution_price" inputmode="decimal" placeholder="e.g. 102.25000000" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm tabular-nums" /></label>
                    <label class="text-xs text-slate-400">Price currency<input v-model="form.currency_code" maxlength="3" minlength="3" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm uppercase" /></label>
                    <label class="text-xs text-slate-400">Broker reference (optional)<input v-model="form.broker_reference" maxlength="120" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400">Source type<select v-model="form.source_type" required class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="broker_statement">Broker statement</option><option value="broker_report">Broker report</option><option value="mt5_export">MT5 export</option><option value="manual_record">Manual record</option><option value="other">Other</option></select></label>
                    <label class="text-xs text-slate-400">Source reference<input v-model="form.source_reference" required maxlength="255" placeholder="Statement ID, report name or reference" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <label class="text-xs text-slate-400 md:col-span-2 lg:col-span-3">Source description<textarea v-model="form.source_note" required minlength="8" maxlength="1000" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" placeholder="Describe where the activity details came from and what was reviewed." /></label>
                    <label v-if="editingUuid" class="text-xs text-slate-400 md:col-span-2 lg:col-span-3">Draft update reason<textarea v-model="form.update_note" required minlength="8" maxlength="500" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                    <div class="flex justify-end md:col-span-2 lg:col-span-3"><button :disabled="form.processing" class="rounded bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50">{{ editingUuid ? 'Save draft changes' : 'Save activity draft' }}</button></div>
                </form>
            </section>
            <p v-else-if="permissions.createOwn && profile?.status === 'approved'" class="rounded-lg border border-slate-800 bg-slate-900 p-4 text-sm text-slate-400">No active approved mandate assignment is available for recording activity.</p>
            <p v-else-if="permissions.createOwn" class="rounded-lg border border-slate-800 bg-slate-900 p-4 text-sm text-slate-400">An approved trader profile is required before activity can be recorded.</p>

            <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                <h2 class="text-lg font-semibold">My activity records</h2>
                <div class="mt-4 space-y-3">
                    <article v-for="record in ownRecords" :key="record.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div><p class="font-semibold">{{ record.activity_code }} · {{ record.instrument_name }} <span class="text-xs uppercase text-slate-400">{{ record.side }}</span></p><p class="mt-1 text-xs text-slate-400">{{ record.mandate?.mandate_code }} · {{ record.trade_date }} · {{ record.currency_code }}</p></div>
                            <span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ labelStatus(record.status) }}</span>
                        </div>
                        <div class="mt-3 grid gap-2 text-xs text-slate-300 sm:grid-cols-2 lg:grid-cols-4">
                            <p>Quantity: <span class="tabular-nums">{{ record.quantity }}</span></p><p>Execution price: <span class="tabular-nums">{{ record.execution_price }} {{ record.currency_code }}</span></p><p>Source: {{ record.source_type.replace('_', ' ') }}</p><p>Reference: {{ record.source_reference }}</p>
                        </div>
                        <p class="mt-2 text-xs text-slate-400">{{ record.source_note }}</p>
                        <p v-if="record.review_note" class="mt-2 text-xs text-amber-300">Review note: {{ record.review_note }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button v-if="record.status === 'draft' && permissions.createOwn" @click="editActivity(record)" class="rounded border border-slate-700 px-3 py-1.5 text-xs">Edit draft</button>
                            <button v-if="record.status === 'draft' && permissions.submitOwn" @click="submitActivity(record.uuid)" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Submit for review</button>
                        </div>
                    </article>
                    <p v-if="!ownRecords.length" class="text-sm text-slate-500">No activity records have been submitted.</p>
                </div>
            </section>

            <section v-if="permissions.managementRead" class="space-y-4">
                <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <h2 class="text-lg font-semibold">Management activity register</h2>
                    <p class="mt-1 text-xs text-slate-400">Summaries count records by currency and status. Quantities and prices are not converted or combined across currencies.</p>
                    <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="applyFilters">
                        <label class="text-xs text-slate-400">From<input v-model="filters.from" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">To<input v-model="filters.to" type="date" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm" /></label>
                        <label class="text-xs text-slate-400">Status<select v-model="filters.status" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm"><option value="">All statuses</option><option value="draft">Draft</option><option value="in_review">In review</option><option value="verified">Verified</option><option value="rejected">Rejected</option></select></label>
                        <label class="text-xs text-slate-400">Currency<input v-model="filters.currency_code" maxlength="3" class="mt-1 w-full rounded border border-slate-700 bg-slate-950 p-2 text-sm uppercase" /></label>
                        <div class="flex gap-2 sm:col-span-2 lg:col-span-4"><button class="rounded bg-emerald-400 px-4 py-2 text-xs font-semibold text-slate-950">Apply filters</button><button type="button" @click="clearFilters" class="rounded border border-slate-700 px-4 py-2 text-xs">Clear</button></div>
                    </form>
                    <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        <div v-for="item in summary" :key="item.currency_code + item.status" class="rounded border border-slate-800 bg-slate-950 p-3"><p class="text-xs uppercase text-slate-500">{{ item.currency_code }} · {{ labelStatus(item.status) }}</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ item.record_count }}</p><p class="text-[10px] text-slate-500">Records</p></div>
                        <p v-if="!summary.length" class="text-xs text-slate-500">No records match these filters.</p>
                    </div>
                </div>
                <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
                    <div class="space-y-3">
                        <article v-for="record in managementRecords" :key="record.uuid" class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-semibold">{{ record.activity_code }} · {{ record.profile?.trader_code }} · {{ record.profile?.user?.name }}</p><p class="mt-1 text-xs text-slate-400">{{ record.mandate?.mandate_code }} · {{ record.instrument_name }} · {{ record.side }} · {{ record.trade_date }}</p></div><span class="rounded-full border border-slate-700 px-3 py-1 text-xs capitalize">{{ labelStatus(record.status) }}</span></div>
                            <div class="mt-2 grid gap-2 text-xs text-slate-300 sm:grid-cols-2 lg:grid-cols-4"><p>Quantity: {{ record.quantity }}</p><p>Price: {{ record.execution_price }} {{ record.currency_code }}</p><p>Source: {{ record.source_type.replace('_', ' ') }}</p><p>Reference: {{ record.source_reference }}</p></div>
                            <p class="mt-2 text-xs text-slate-400">{{ record.source_note }}</p>
                            <p class="mt-1 text-xs text-slate-500">Maker: {{ record.creator?.name }} · Reviewer: {{ record.reviewer?.name || '—' }}</p>
                            <p v-if="record.review_note" class="mt-1 text-xs text-amber-300">{{ record.review_note }}</p>
                            <div v-if="permissions.verify && record.status === 'in_review'" class="mt-3 flex flex-wrap gap-2"><button @click="reviewActivity(record.uuid, 'verify')" class="rounded border border-emerald-700 px-3 py-1.5 text-xs text-emerald-300">Verify source review</button><button @click="reviewActivity(record.uuid, 'reject')" class="rounded border border-rose-800 px-3 py-1.5 text-xs text-rose-300">Reject record</button></div>
                        </article>
                        <p v-if="!managementRecords.length" class="text-sm text-slate-500">No activity records match the selected filters.</p>
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>
